<?php

namespace Tests\Feature;

use App\Filament\Pages\CollectionCoverage;
use App\Filament\Pages\ObservatoryAssessment;
use App\Filament\Pages\ProjectScope;
use App\Filament\Resources\ApiCredentials\Pages\ListApiCredentials;
use App\Filament\Resources\Entries\EntryResource;
use App\Filament\Resources\Entries\Pages\ListEntries;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Sources\Pages\ListSources;
use App\Filament\Widgets\PendingEntries;
use App\Models\ApiCredential;
use App\Models\CollectionRun;
use App\Models\Entry;
use App\Models\Project;
use App\Models\User;
use App\Services\DailyCollection;
use App\Services\EntryIngestor;
use App\Services\ProjectRegistry;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectWorkspaceTest extends TestCase
{
    use DatabaseTransactions;

    private Project $first;

    private Project $second;

    private Entry $firstEntry;

    private Entry $secondEntry;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.connections.mysql.database') !== 'prism_testing') {
            throw new \RuntimeException('Use the dedicated MySQL test database.');
        }
        $definition = json_decode(file_get_contents(base_path('projects/election-issues-2027.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->first = app(ProjectRegistry::class)->sync($definition);
        $definition['slug'] = 'public-health-monitor';
        $definition['name'] = 'Public Health Coverage Monitor';
        $definition['description'] = 'A separate project with its own monitoring scope.';
        $this->second = app(ProjectRegistry::class)->sync($definition);
        $this->second->sources()->where('slug', 'punch')->update(['name' => 'Second project source']);
        $this->firstEntry = $this->import($this->first, 'First project article');
        $this->secondEntry = $this->import($this->second, 'Second project article');
        $this->admin = User::factory()->create();
        $this->admin->role = 'admin';
        $this->admin->save();
        $this->actingAs($this->admin);
    }

    private function import(Project $project, string $title): Entry
    {
        $run = CollectionRun::create(['project_id' => $project->id, 'source_id' => $project->sources()->where('slug', 'punch')->value('id'), 'config_version' => $project->config_version]);
        app(EntryIngestor::class)->ingest($run, ['title' => $title, 'source_url' => 'https://punchng.com/project-sample', 'published_at' => '2026-09-01T10:00:00Z', 'summary' => 'Sample summary', 'body' => 'Source text']);

        return $project->entries()->firstOrFail();
    }

    private function open(Project $project): void
    {
        Filament::setCurrentPanel(Filament::getPanel('project'));
        Filament::setTenant($project);
        Filament::bootCurrentPanel();
    }

    public function test_retry_day_preserves_checkpoints_and_completed_empty_results(): void
    {
        $this->first->update(['is_active' => true]);
        $this->open($this->first);
        $source = $this->first->sources()->where('slug', 'icir')->firstOrFail();
        $source->update(['is_enabled' => true]);
        $attributes = ['target_day' => '2026-08-19', 'kind' => 'day_archive', 'daily_scope' => DailyCollection::scope($this->first), 'config_version' => $this->first->config_version];
        $failed = $this->first->runs()->create($attributes + ['source_id' => $source->id, 'status' => 'failed', 'checkpoint' => ['page' => 0, 'remaining' => ['https://www.icirnigeria.org/story']]]);
        $empty = $this->first->runs()->create($attributes + ['source_id' => $this->firstEntry->source_id, 'status' => 'completed', 'finished_at' => now()]);
        $other = $this->first->runs()->create(array_replace($attributes, ['target_day' => '2026-08-20', 'source_id' => $source->id, 'status' => 'failed']));
        Livewire::test(CollectionCoverage::class)->set('day', '2026-08-19')->assertSee('Days with coverage gaps')
            ->assertSee('Checked, zero matches')->call('retryDay', '2026-08-19');
        $this->assertSame('waiting', $failed->fresh()->status);
        $this->assertSame($failed->checkpoint, $failed->fresh()->checkpoint);
        $this->assertSame('completed', $empty->fresh()->status);
        $this->assertSame('failed', $other->fresh()->status);
    }

    public function test_review_queue_can_jump_to_its_last_numbered_page(): void
    {
        $this->open($this->first);
        for ($i = 1; $i <= 10; $i++) {
            $entry = $this->firstEntry->replicate();
            $entry->forceFill(['url_hash' => hash('sha256', "pagination-$i"), 'article_published_at' => $this->firstEntry->article_published_at->copy()->addMinutes($i)])->save();
        }
        $widget = Livewire::test(PendingEntries::class);
        $pages = $widget->instance()->getTableRecords();
        $this->assertSame(3, $pages->lastPage());
        $widget->call('gotoPage', 3, $pages->getPageName())->assertCanSeeTableRecords([$this->firstEntry]);
        $this->assertSame(3, $widget->instance()->getTableRecords()->currentPage());
    }

    public function test_review_tables_group_backfills_by_lagos_publication_day(): void
    {
        $this->open($this->first);
        $this->firstEntry->update(['article_published_at' => '2026-09-01 22:59:59', 'collected_at' => now()]);
        $later = $this->firstEntry->replicate();
        $later->forceFill(['url_hash' => hash('sha256', 'later'), 'title' => 'Next day story', 'article_published_at' => '2026-09-01 23:00:00', 'collected_at' => now()->subDay()])->save();
        foreach ([PendingEntries::class, ListEntries::class] as $component) {
            Livewire::test($component)->assertSeeInOrder(['2 September 2026', 'Next day story', '1 September 2026', $this->firstEntry->title])
                ->assertDontSee($this->secondEntry->title);
        }
    }

    public function test_nation_manual_intake_opens_one_pending_article_and_validates_its_source_and_date(): void
    {
        $project = app(ProjectRegistry::class)->sync(json_decode(file_get_contents(base_path('projects/security-observatory.json')), true, flags: JSON_THROW_ON_ERROR));
        $this->open($project);
        $source = $project->sources()->where('slug', 'the-nation')->firstOrFail();
        $form = ['source_url' => 'https://www.thenationonlineng.net/sample-incident/?utm_source=test#story',
            'title' => 'Sample incident report', 'published_at' => '2026-02-01', 'summary' => 'Sample evidence excerpt.'];
        $page = fn () => Livewire::test(ListSources::class);
        $page()->callTableAction('manualIntake', $source, data: array_replace($form, ['published_at' => '2026-01-31']))
            ->assertHasActionErrors(['published_at']);
        $page()->callTableAction('manualIntake', $source, data: array_replace($form, ['source_url' => 'https://other.example/story']))
            ->assertHasActionErrors(['source_url']);
        $page()->callTableAction('manualIntake', $source, data: $form)->assertHasNoActionErrors();
        $entry = $project->entries()->where('source_url', 'https://thenationonlineng.net/sample-incident/')->sole();
        $this->assertSame('pending', $entry->status);
        $this->assertNull($entry->published_payload);
        $this->assertSame($form['summary'], $entry->raw_payload['summary']);
        $this->assertArrayNotHasKey('date', $entry->working_payload);
        $page()->callTableAction('manualIntake', $source, data: array_replace($form, ['source_url' => 'https://thenationonlineng.net/sample-incident', 'title' => 'Duplicate']))
            ->assertRedirect(EntryResource::getUrl('edit', ['record' => $entry]));
        $this->assertSame($form['title'], $entry->fresh()->title);
        $this->assertSame(1, $source->events()->where('action', 'manual_intake')->count());
    }

    public function test_schedule_action_validates_deadline_and_persists_project_cadence(): void
    {
        $this->open($this->first);
        $schedule = ['window_type' => 'range', 'refresh_minutes' => 240, 'collection_starts_at' => '2027-01-01 00:00:00',
            'coverage_ends_at' => '2027-02-01 18:00:00', 'collection_deadline' => '2027-02-01 16:00:00'];
        Livewire::test(CollectionCoverage::class)->callAction('schedule', data: $schedule)
            ->assertHasActionErrors(['collection_deadline']);
        $schedule['collection_deadline'] = '2027-02-02 00:00:00';
        Livewire::test(CollectionCoverage::class)->callAction('schedule', data: $schedule)
            ->assertHasNoActionErrors();
        $this->assertSame(240, $this->first->fresh()->refresh_minutes);
        $this->assertSame(60, $this->second->fresh()->refresh_minutes);
    }

    public function test_edit_collection_keywords_applies_only_to_current_project(): void
    {
        $this->open($this->first);
        Livewire::test(ProjectScope::class)->callAction('keywords', data: ['keywords' => ['ballot theft', 'observer']])
            ->assertHasNoActionErrors();
        $this->assertSame(['ballot theft', 'observer'], $this->first->fresh()->collection_keywords);
        Livewire::test(ProjectScope::class)->callAction('keywords', data: ['keywords' => []])
            ->assertHasNoActionErrors();
        $this->assertSame([], $this->first->fresh()->collection_keywords);
        $this->assertNull($this->second->fresh()->collection_keywords);
    }

    public function test_observatory_assessment_guidance_is_project_scoped_and_versioned(): void
    {
        $project = app(ProjectRegistry::class)->sync(json_decode(file_get_contents(base_path('projects/security-observatory.json')), true));
        $url = '/admin/workspaces/security-observatory/ai-assessment';
        $this->get($url)->assertOk()->assertSee('Worked examples')->assertSee('Owerri aircraft crash')->assertSee('Inactive');
        $this->get('/admin/workspaces/security-observatory/project-scope')->assertOk()->assertSee($url, false);
        $this->get('/admin/workspaces/'.$this->first->slug.'/ai-assessment')->assertForbidden();
        $this->open($project);
        $page = Livewire::test(ObservatoryAssessment::class);
        $version = $page->viewData('version');
        $page->callAction('aiSettings', data: ['context' => 'Local context', 'instructions' => 'Retain evidence', 'examples' => 'Incident example'])
            ->assertHasNoActionErrors()->assertSee('Local context')->assertDontSee($version);
    }

    public function test_scope_page_changes_publication_start_and_refresh_interval(): void
    {
        $this->open($this->first);
        Livewire::test(ProjectScope::class)->assertSee('Edit dates & timing')
            ->callAction('schedule', data: ['window_type' => 'ongoing', 'starts_on' => '2026-08-01 14:30:00', 'refresh_minutes' => 90])
            ->assertHasNoActionErrors()->assertSee('1 Aug 2026')->assertSee('90 minutes');
        $definition = json_decode(file_get_contents(base_path('projects/election-issues-2027.json')), true);
        $definition['description'] .= ' Updated.';
        $project = app(ProjectRegistry::class)->sync($definition);
        $this->assertSame('2026-08-01 14:30:00', $project->starts_on->toDateTimeString());
    }

    public function test_application_interval_updates_both_projects_and_restores_their_schedules(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
        $planned = now()->startOfMinute();
        $this->first->update(['refresh_minutes' => 120, 'next_collection_at' => $planned->copy()->addMinutes(120)]);
        Livewire::test(ListProjects::class)->callAction('collectionSettings', data: ['refresh_minutes' => 0])->assertHasActionErrors(['refresh_minutes']);
        Livewire::test(ListProjects::class)->callAction('collectionSettings', data: ['refresh_minutes' => 10])->assertHasNoActionErrors();
        $this->assertSame(10, $this->first->fresh()->refresh_minutes);
        $this->assertSame(10, $this->second->fresh()->refresh_minutes);
        $this->assertTrue($planned->copy()->addMinutes(10)->eq($this->first->fresh()->next_collection_at));
        Livewire::test(ListProjects::class)->callAction('collectionSettings', data: ['refresh_minutes' => null])->assertHasNoActionErrors();
        $this->assertSame(120, $this->first->fresh()->refresh_minutes);
        $this->assertSame(60, $this->second->fresh()->refresh_minutes);
    }

    public function test_directory_shows_compact_projects_and_opens_a_workspace(): void
    {
        $url = ProjectResource::workspaceUrl($this->first);
        $this->get('/admin/projects')->assertOk()->assertSee('Open project')->assertSee($url, false)
            ->assertSee($this->first->name)->assertSee($this->second->name)
            ->assertDontSee($this->first->description)->assertDontSee('Source health');
        $this->get($url)->assertOk()->assertSee($this->first->name);
    }

    public function test_project_directory_search_finds_projects_and_can_be_cleared(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
        Livewire::test(ListProjects::class)
            ->assertSee($this->first->name)->assertSee($this->second->name)
            ->set('search', 'Public Health')->assertSee($this->second->name)->assertDontSee($this->first->name)
            ->set('search', 'no matching workspace')->assertSee('No matching projects')
            ->set('search', '')->assertSee($this->first->name)->assertSee($this->second->name);
    }

    public function test_entry_list_is_scoped_and_cannot_open_a_record_under_another_project(): void
    {
        $this->open($this->first);
        Livewire::test(ListEntries::class)->assertCanSeeTableRecords([$this->firstEntry])->assertCanNotSeeTableRecords([$this->secondEntry]);
        $this->get('/admin/workspaces/'.$this->first->slug.'/entries/'.$this->secondEntry->id.'/edit')->assertNotFound();
        $this->get('/admin/workspaces/'.$this->second->slug.'/entries/'.$this->secondEntry->id.'/edit')->assertOk();
    }

    public function test_sources_and_history_stay_in_the_selected_workspace(): void
    {
        $this->get('/admin/workspaces/'.$this->first->slug.'/collection-coverage')->assertOk()->assertSee('Archive coverage unknown')->assertDontSee('Second project source');
        $this->get('/admin/workspaces/'.$this->first->slug.'/sources')->assertOk()->assertDontSee('Second project source');
        $this->get('/admin/workspaces/'.$this->second->slug.'/sources')->assertOk()->assertSee('Second project source');
        $this->get('/admin/workspaces/'.$this->first->slug.'/collection-runs')->assertOk()->assertDontSee('Second project source');
        $this->get('/admin/workspaces/'.$this->first->slug.'/exports')->assertOk()->assertSee('/api/v1/projects/'.$this->first->slug.'/entries')->assertDontSee('/api/v1/projects/'.$this->second->slug.'/entries');
    }

    public function test_project_api_tokens_cannot_be_issued_for_a_different_project_from_the_workspace(): void
    {
        $otherToken = ApiCredential::create(['project_id' => $this->second->id, 'name' => 'Other project credential', 'token_hash' => hash('sha256', 'other')]);
        $this->open($this->first);
        Livewire::test(ListApiCredentials::class)
            ->assertCanNotSeeTableRecords([$otherToken])
            ->callTableAction('issue', data: ['project_id' => $this->second->id, 'name' => 'Workspace application', 'days' => 30])
            ->assertHasNoActionErrors();
        $credential = ApiCredential::withoutGlobalScopes()->where('name', 'Workspace application')->firstOrFail();
        $this->assertSame($this->first->id, $credential->project_id);
    }
}
