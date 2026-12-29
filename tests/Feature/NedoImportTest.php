<?php

namespace Tests\Feature;

use App\Filament\Pages\NedoInbox;
use App\Models\NedoImportSetting;
use App\Models\NedoPost;
use App\Models\NedoSubmission;
use App\Models\Project;
use App\Models\User;
use App\Services\NedoEvidence;
use App\Services\NedoImport;
use App\Services\ProjectRegistry;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class NedoImportTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private NedoImportSetting $setting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = app(ProjectRegistry::class)->sync(json_decode(file_get_contents(base_path('projects/nedo-election-updates.json')), true));
        $this->setting = NedoImportSetting::updateOrCreate(['project_id' => $this->project->id], ['cycle_id' => 15, 'cycle_name' => 'Cycle 15', 'scheduled' => false]);
        config(['nedo_import.base_url' => 'https://partner.example.test/api/v1/partner', 'nedo_import.token' => 'fake-test-token']);
        Http::preventStrayRequests();
    }

    private function row(string $kind, int $id, int $cycle = 15): array
    {
        $data = ['id' => $id, 'election_cycle_id' => $cycle, 'location' => ['state' => ['name' => 'Ekiti'], 'lga' => 'Irepodun'], 'submitted_at' => '2026-12-01T04:00:00+01:00', 'contributor' => ['name' => 'Private Observer']];
        if ($kind === 'incident') {
            return $data + ['incidence_details' => ['category' => 'Logistics', 'description' => 'Incident description', 'time' => '02:30', 'media_files' => ['https://example.test/image.jpg', 'javascript:alert(1)']]];
        }

        return $data + ['type' => ['during', 'pre', 'post'][$id % 3], 'questionnaire' => ['title' => 'Observed update', 'questions' => [['title' => 'Opening time', 'wording' => 'When did polling start?']]], 'answers' => [['value' => '08:00']]];
    }

    private function fakeFeed(): void
    {
        Http::fake(function (Request $request) {
            $data = $request->data();
            $this->assertSame(15, (int) $data['election_cycle_id']);
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer fake-test-token'));
            $page = (int) $data['page'];
            $updates = str_contains($request->url(), '/updates?');
            $rows = $updates ? ($page === 1 ? [$this->row('update', 1), $this->row('update', 2)] : [$this->row('update', 3)]) : [$this->row('incident', 1)];

            return Http::response(['meta' => ['current_page' => $page, 'total_pages' => $updates ? 2 : 1], 'data' => $rows]);
        });
    }

    public function test_all_four_views_are_imported_privately_across_pages_and_repeat_import_is_idempotent(): void
    {
        $this->fakeFeed();
        $import = app(NedoImport::class);
        $this->assertSame(['update' => 3, 'incident' => 1, 'existing' => 0], $import->collect($this->project));
        $this->assertSame(['update' => 0, 'incident' => 0, 'existing' => 4], $import->collect($this->project));
        $this->assertEqualsCanonicalizing(['pre', 'during', 'post', 'incident'], NedoSubmission::where('project_id', $this->project->id)->pluck('category')->all());
        $incident = NedoSubmission::where('project_id', $this->project->id)->where('kind', 'incident')->sole();
        $this->assertArrayNotHasKey('contributor', $incident->payload);
        $this->assertEquals('Ekiti · Irepodun', $incident->location);
        $this->assertSame(['https://example.test/image.jpg'], NedoSubmission::mediaLinks($incident->payload['incidence_details']['media_files']));
        $this->assertNull($import->collect($this->project, dueOnly: true));
        $this->assertNotNull($this->setting->refresh()->last_success_at);
    }

    public function test_import_fails_closed_on_cycle_leak_and_retains_earlier_page_for_retry(): void
    {
        Http::fakeSequence()->push(['meta' => ['current_page' => 1, 'total_pages' => 1], 'data' => [$this->row('update', 1)]])
            ->push(['meta' => ['current_page' => 1, 'total_pages' => 1], 'data' => [$this->row('incident', 1, 2)]]);
        try {
            app(NedoImport::class)->collect($this->project);
            $this->fail('The import should reject an out-of-cycle incident.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('outside the selected', $e->getMessage());
        }
        $this->assertDatabaseHas('nedo_submissions', ['project_id' => $this->project->id, 'kind' => 'update', 'remote_id' => '1', 'cycle_id' => 15]);
        $this->assertDatabaseMissing('nedo_submissions', ['project_id' => $this->project->id, 'cycle_id' => 2]);
        $this->assertNotNull($this->setting->refresh()->last_error);
        $this->assertNull($this->setting->last_success_at);
    }

    public function test_unit_progress_combines_distinct_answers_and_filters_each_feed(): void
    {
        $this->fakeFeed();
        app(NedoImport::class)->collect($this->project);
        $report = NedoSubmission::where('project_id', $this->project->id)->where('category', 'pre')->sole();
        $payload = $report->payload;
        $payload['location']['registration_area'] = ['name' => 'Makera'];
        $payload['questionnaire']['questions'][] = ['title' => 'Queue length', 'wording' => 'How many people were waiting?'];
        $report->update(['payload' => $payload]);
        $payload['location']['polling_unit'] = ['name' => 'School gate'];
        $payload['answers'] = [1 => ['value' => 0]];
        $report->replicate()->fill(['remote_id' => 'second-report', 'payload' => $payload])->save();

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('project');
        Filament::setTenant($this->project);
        Filament::bootCurrentPanel();

        Livewire::test(NedoInbox::class)->set('filters.phase', 'pre')
            ->set('filters.question', 'Queue length')->assertSee('2 of 2 questions answered')
            ->assertSee('Ward · Makera')->assertDontSee('Polling unit · School gate')->assertSee('Incident description')
            ->set('filters.incidentType', 'Other')->assertDontSee('Incident description')
            ->assertSee('2 of 2 questions answered')->set('filters.state', 'Different state')
            ->assertDontSee('Ward · Makera')->assertSet('filters.question', '');
    }

    public function test_admin_inbox_scopes_visible_rows_and_shows_questions_with_answers(): void
    {
        $this->fakeFeed();
        app(NedoImport::class)->collect($this->project);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('project');
        Filament::setTenant($this->project);
        Filament::bootCurrentPanel();
        $record = NedoSubmission::where('project_id', $this->project->id)->where('kind', 'update')->firstOrFail();
        $other = $record->replicate();
        $other->fill(['remote_id' => 'hidden-cycle', 'cycle_id' => 9, 'summary' => 'Different cycle'])->save();
        $page = Livewire::test(NedoInbox::class)->assertSee('Updates')->assertSee('Post composer')->assertSee('Incidents')->assertDontSee('Different cycle')
            ->assertSee('1. Opening time')->assertSee('When did polling start?')->assertSee('Response: 08:00')
            ->assertSee('Location unavailable')->assertSee('Ward name unavailable')->assertSee('1 of 1 questions answered')->assertSee('Irepodun · Ekiti')->assertSee('02:30')
            ->assertSee('Incident description')->assertSee('Read submission')->assertSee('width="75" height="75"', false);
        $incident = NedoSubmission::where('kind', 'incident')->where('project_id', $this->project->id)->sole();
        $page->set('selected', [NedoEvidence::key($record, 0), NedoEvidence::key($incident)])->set('copy.headline', 'Voting update')->set('copy.caption', 'Observers have submitted reports.')
            ->call('saveDraft')->assertHasNoErrors();
        $post = NedoPost::where('project_id', $this->project->id)->sole();
        $this->assertEqualsCanonicalizing([$record->id, $incident->id], $post->submission_ids);
        $this->assertNull($post->published_at);
    }
}
