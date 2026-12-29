<?php

namespace Tests\Feature;

use App\Filament\Resources\Entries\Pages\EditEntry;
use App\Models\PlatformAiSetting;
use App\Models\User;
use App\Services\AiConnection;
use App\Services\ProjectRegistry;
use App\Services\PublishedEntries;
use App\Services\ReportEvidence;
use App\Services\ReviewService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ReportEvidenceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_ai_assessment_preserves_editorial_fields_and_skips_completed_work(): void
    {
        config(['editorial_ai.observatory_enabled' => true, 'editorial_ai.key' => 'test-key']);
        PlatformAiSetting::activate(['provider' => 'openai', 'model' => 'test-model', 'key' => 'test-key']);
        $project = app(ProjectRegistry::class)->sync(json_decode(file_get_contents(base_path('projects/security-observatory.json')), true));
        $project->update(['ai_settings' => ['instructions' => 'Use the newsroom evidence policy.']]);
        $source = $project->sources()->firstOrFail();
        $raw = ['title' => 'Owerri crash follow-up', 'body' => 'Four people died. One person survived.'];
        $entry = $project->entries()->create(['source_id' => $source->id, 'source_url' => $source->url, 'url_hash' => hash('sha256', $source->url), 'content_hash' => hash('sha256', 'sample'), 'config_version' => $project->config_version, 'title' => $raw['title'], 'raw_payload' => $raw, 'working_payload' => ['title' => 'Editor headline'], 'review_notes' => 'Follow-up verified', 'collected_at' => now()]);
        $before = $entry->fresh()->only(['working_payload', 'status', 'review_notes', 'lock_version', 'incident_assessment']);
        $this->mock(AiConnection::class)->shouldReceive('structured')->once()
            ->withArgs(fn ($connection, $prompt, $input) => str_contains($prompt, 'newsroom evidence policy') && str_contains($input, 'Four people died'))
            ->andReturn([$entry->id => ['notes' => 'Injury count not established.', 'passage' => 1]]);
        foreach ([1, 2] as $attempt) {
            $this->artisan('prism:assess-observatory', ['--entry' => $entry->id])->assertSuccessful();
        }
        $entry->refresh();
        $this->assertSame($before, $entry->only(array_keys($before)));
        $this->assertSame('Four people died.', $entry->ai_assessment['quote']);
        $this->assertSame('test-model', $entry->ai_assessment['model']);
    }

    public function test_split_incident_retains_report_without_first_incident_suggestions(): void
    {
        $project = app(ProjectRegistry::class)->sync(json_decode(file_get_contents(base_path('projects/security-observatory.json')), true));
        $source = $project->sources()->firstOrFail();
        $raw = ['title' => 'Gunmen attack village in Kaduna', 'body' => 'The attack occurred in Kaduna State on December 15, 2026. Four residents were killed.', 'published_at' => '2026-12-18'];
        $original = $project->entries()->create(['source_id' => $source->id, 'source_url' => $source->url, 'url_hash' => hash('sha256', $source->url), 'content_hash' => hash('sha256', 'sample'), 'config_version' => $project->config_version, 'title' => $raw['title'], 'raw_payload' => $raw, 'working_payload' => $raw, 'collected_at' => now()]);
        $this->assertSame(4, $original->working_payload['fatalities']);
        $split = app(ReviewService::class)->additionalIncident($original, User::factory()->create(['role' => 'admin']));
        $this->artisan('prism:prepare-incident-drafts')->assertSuccessful();
        $this->assertEquals($original->raw_payload, $split->refresh()->raw_payload);
        foreach (['date', 'state', 'fatalities', 'injuries'] as $field) {
            $this->assertArrayNotHasKey($field, $split->working_payload);
        }
    }

    public function test_casualty_recheck_only_clears_untouched_pending_suggestions(): void
    {
        $project = app(ProjectRegistry::class)->sync(json_decode(file_get_contents(base_path('projects/security-observatory.json')), true));
        $source = $project->sources()->firstOrFail();
        $raw = ['title' => 'Gunmen attack village in Kaduna', 'body' => 'Eleven to 15 people were killed. 10–15 residents were wounded.'];
        $entry = $project->entries()->create(['source_id' => $source->id, 'source_url' => $source->url, 'url_hash' => hash('sha256', $source->url), 'content_hash' => hash('sha256', 'sample'), 'config_version' => $project->config_version, 'title' => $raw['title'], 'raw_payload' => $raw, 'working_payload' => $raw, 'collected_at' => now()]);
        $old = $entry->incident_assessment;
        $old['suggestions'] += ['fatalities' => 15, 'injuries' => 15];
        $entry->update(['incident_assessment' => $old, 'working_payload' => $entry->working_payload + ['fatalities' => 15, 'injuries' => 3]]);
        $this->artisan('prism:prepare-incident-drafts --recheck-casualties --dry-run')->assertSuccessful();
        $this->assertSame(15, $entry->refresh()->working_payload['fatalities']);
        $this->artisan('prism:prepare-incident-drafts --recheck-casualties')->assertSuccessful();
        $this->assertArrayNotHasKey('fatalities', $entry->refresh()->working_payload);
        $this->assertSame(3, $entry->working_payload['injuries']);
        $this->assertStringContainsString('Eleven to 15', $entry->working_payload['casualty_evidence']);
        $this->artisan('prism:prepare-incident-drafts --recheck-casualties')->expectsOutput('Updated 0 pending entries.')->assertSuccessful();
    }

    public function test_two_reports_publish_one_incident_with_reviewed_disagreement(): void
    {
        $def = json_decode(file_get_contents(base_path('projects/security-observatory.json')), true);
        $def['slug'] = 'grouped-evidence-test';
        $def['fields'] = array_values(array_filter($def['fields'], fn ($f) => in_array($f['key'], ['title', 'published_at', 'fatalities', 'injuries'])));
        $project = app(ProjectRegistry::class)->sync($def);
        $user = User::factory()->create(['role' => 'admin']);
        $records = [];
        foreach ($project->sources()->limit(2)->get() as $i => $source) {
            $payload = ['title' => 'One incident', 'published_at' => '2026-06-01', 'fatalities' => $i ? 5 : 3];
            $records[] = $project->entries()->create(['source_id' => $source->id, 'source_url' => $source->url, 'url_hash' => hash('sha256', $source->url), 'content_hash' => hash('sha256', 'report'), 'config_version' => $project->config_version, 'title' => 'One incident', 'raw_payload' => $payload, 'working_payload' => $payload, 'collected_at' => now()])->refresh();
        }
        [$main,$second] = $records;
        $evidence = app(ReportEvidence::class);
        $this->actingAs($user);
        Filament::setCurrentPanel('project');
        Filament::setTenant($project);
        Filament::bootCurrentPanel();
        Livewire::test(EditEntry::class, ['record' => $main->id])
            ->callAction('reportEvidence', data: ['origin' => 'Police statement', 'claims' => ['fatalities' => 3]])->assertHasNoActionErrors();
        $this->assertSame(3, $main->refresh()->report_evidence['claims']['fatalities']);
        $evidence->save($second, $user, ['primary_entry_id' => $main->id, 'origin' => 'Hospital', 'claims' => ['fatalities' => 5]], $second->lock_version);
        $main->refresh();
        $review = app(ReviewService::class);
        try {
            $review->act($main, $user, $main->lock_version, 'approved');
            $this->fail('Conflicts need an editorial decision.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('fatalities', $e->errors());
        }
        $published = app(PublishedEntries::class);
        $main = $review->act($main, $user, $main->lock_version, 'approved', decisions: ['fatalities' => ['source' => 'disputed', 'reason' => 'Awaiting confirmation']]);
        $this->assertNull($main->published_payload['fatalities']);
        $this->assertSame(2, $main->published_evidence['outlet_count']);
        $this->assertSame(2, $main->published_evidence['identified_origin_count']);
        $this->assertSame(1, $published->query($project, true)->count());
        $main = $review->act($main, $user, $main->lock_version, 'approved', decisions: ['fatalities' => ['source' => $second->id, 'reason' => 'Hospital supplied updated count']]);
        $this->assertSame(5, $main->published_payload['fatalities']);
        $this->assertSame('resolved', $main->published_evidence['fields']['fatalities']['status']);
        $this->assertSame([3, 5], array_column(array_column($main->published_evidence['reports'], 'claims'), 'fatalities'));
        $this->assertStringContainsString('Hospital supplied updated count', TestResponse::fromBaseResponse($published->csv($project))->streamedContent());
    }
}
