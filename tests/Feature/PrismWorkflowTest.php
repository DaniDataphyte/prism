<?php

namespace Tests\Feature;

use App\Filament\Resources\Entries\Pages\EditEntry;
use App\Jobs\CollectSource;
use App\Models\ApiCredential;
use App\Models\CollectionRun;
use App\Models\Entry;
use App\Models\Project;
use App\Models\ProjectRole;
use App\Models\User;
use App\Services\CollectionDispatcher;
use App\Services\EntryIngestor;
use App\Services\ProjectRegistry;
use App\Services\ReviewService;
use App\Services\ScraperRunner;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PrismWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private CollectionRun $run;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.connections.mysql.database') !== 'prism_testing') {
            throw new \RuntimeException('Tests must use the dedicated prism_testing database.');
        }
        $this->project = app(ProjectRegistry::class)->sync(json_decode(file_get_contents(base_path('projects/election-issues-2027.json')), true, flags: JSON_THROW_ON_ERROR));
        $this->editor = User::factory()->create();
        $this->editor->projects()->attach($this->project, ['project_role_id' => ProjectRole::where('name', 'Editor')->value('id')]);
        $this->run = CollectionRun::create(['project_id' => $this->project->id, 'source_id' => $this->project->sources()->where('slug', 'punch')->first()->id, 'config_version' => $this->project->config_version]);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace(['source_url' => 'https://punchng.com/election-sample/', 'title' => 'Election readiness reporting', 'summary' => 'An editorial summary of the reporting.', 'body' => 'Captured source text.', 'author' => 'Reporter', 'published_at' => '2026-09-01T10:00:00+00:00'], $overrides);
    }

    private function entry(): Entry
    {
        app(EntryIngestor::class)->ingest($this->run, $this->payload());

        return Entry::where('project_id', $this->project->id)->firstOrFail();
    }

    private function approve(Entry $entry): Entry
    {
        $service = app(ReviewService::class);
        $entry = $service->act($entry, $this->editor, $entry->lock_version, 'saved', array_replace($entry->working_payload, ['topics' => ['election-technology']]));

        return $service->act($entry, $this->editor, $entry->lock_version, 'approved');
    }

    private function api(string $token = 'test-token', ?Project $project = null): string
    {
        $project ??= $this->project;
        ApiCredential::create(['project_id' => $project->id, 'name' => 'Test application', 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay()]);

        return '/api/v1/projects/'.$project->slug.'/entries';
    }

    public function test_ingestion_is_idempotent_and_respects_scope_and_host(): void
    {
        $ingestor = app(EntryIngestor::class);
        $this->assertSame('collected', $ingestor->ingest($this->run, $this->payload()));
        $this->assertSame('unchanged', $ingestor->ingest($this->run, $this->payload()));
        $this->assertSame('skipped', $ingestor->ingest($this->run, $this->payload(['published_at' => '2026-08-18'])));
        $this->assertSame(1, Entry::count());
        $this->expectException(ValidationException::class);
        $ingestor->ingest($this->run, $this->payload(['source_url' => 'https://other.example/story']));
    }

    public function test_api_exposes_only_approved_snapshot_after_edits_and_recollection(): void
    {
        $entry = $this->entry();
        $url = $this->api();
        $this->withToken('test-token')->getJson($url)->assertOk()->assertJsonCount(0, 'data');
        $entry = $this->approve($entry);
        $this->withToken('test-token')->getJson($url)->assertOk()->assertJsonPath('data.0.data.title', 'Election readiness reporting')->assertJsonMissingPath('data.0.review_notes')->assertJsonMissingPath('data.0.raw_payload');
        $entry = app(ReviewService::class)->act($entry, $this->editor, $entry->lock_version, 'saved', array_replace($entry->working_payload, ['title' => 'Unapproved correction']));
        $this->withToken('test-token')->getJson($url)->assertJsonPath('data.0.data.title', 'Election readiness reporting');
        app(EntryIngestor::class)->ingest($this->run, $this->payload(['body' => 'Updated source text.']));
        $entry->refresh();
        $this->assertSame('Unapproved correction', $entry->working_payload['title']);
        $this->assertSame('Updated source text.', $entry->working_payload['body']);
        $this->withToken('test-token')->getJson($url)->assertJsonPath('data.0.data.body', 'Captured source text.');
        $entry = app(ReviewService::class)->act($entry, $this->editor, $entry->lock_version, 'rejected', notes: 'Needs verification');
        $this->withToken('test-token')->getJson($url)->assertJsonCount(1, 'data');
        app(ReviewService::class)->act($entry, $this->editor, $entry->lock_version, 'withdrawn');
        $this->withToken('test-token')->getJson($url)->assertJsonCount(0, 'data');
        $this->assertGreaterThan(4, $entry->events()->count());
    }

    public function test_editorial_export_includes_pending_entries_with_separate_statuses(): void
    {
        $this->entry();
        $url = $this->api();
        $this->withToken('test-token')->getJson($url.'?scope=all')->assertForbidden();
        ApiCredential::where('project_id', $this->project->id)->update(['editorial_access' => true]);
        $this->getJson($url.'?scope=all&review_status=pending&sort=publication_status')->assertOk()
            ->assertJsonPath('data.0.review_status', 'pending')->assertJsonPath('data.0.publication_status', 'unpublished');
        $this->getJson($url.'?scope=all&publication_status=published')->assertJsonCount(0, 'data');
        $csv = $this->actingAs($this->editor)->get(route('projects.export', [$this->project, 'scope' => 'all']))->assertOk()->streamedContent();
        $this->assertStringContainsString('review_status,publication_status', $csv);
        $this->assertStringContainsString('pending,unpublished', $csv);
    }

    public function test_stale_review_cannot_overwrite_another_editor(): void
    {
        $entry = $this->entry();
        $version = $entry->lock_version;
        app(ReviewService::class)->act($entry, $this->editor, $version, 'saved', $entry->working_payload);
        $this->expectException(ValidationException::class);
        app(ReviewService::class)->act($entry, $this->editor, $version, 'rejected', notes: 'Stale');
    }

    public function test_approval_requires_valid_topics_and_summary(): void
    {
        $entry = $this->entry();
        $this->assertSame(['none-applicable'], $entry->working_payload['topics']);
        $valid = $entry->working_payload;
        foreach ([['topics' => []], ['topics' => ['none-applicable', 'election-technology']], ['summary' => '']] as $invalid) {
            $entry->update(['working_payload' => array_replace($valid, $invalid)]);
            try {
                app(ReviewService::class)->act($entry, $this->editor, $entry->lock_version, 'approved');
                $this->fail('Invalid editorial fields were approved.');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString(array_key_first($invalid), implode(' ', array_keys($exception->errors())));
            }
        }
        $entry->update(['working_payload' => $valid]);
        $approved = app(ReviewService::class)->act($entry, $this->editor, $entry->lock_version, 'approved');
        $this->assertSame(['none-applicable'], $approved->published_payload['topics']);
    }

    public function test_api_rejects_missing_expired_revoked_and_other_project_tokens(): void
    {
        $url = $this->api();
        $this->getJson($url)->assertUnauthorized();
        ApiCredential::query()->update(['expires_at' => now()->subDay()]);
        $this->withToken('test-token')->getJson($url)->assertUnauthorized();
        ApiCredential::query()->update(['expires_at' => now()->addDay(), 'revoked_at' => now()]);
        $this->withToken('test-token')->getJson($url)->assertUnauthorized();
        $definition = json_decode(file_get_contents(base_path('projects/election-issues-2027.json')), true, flags: JSON_THROW_ON_ERROR);
        $definition['slug'] = 'another-project';
        $other = app(ProjectRegistry::class)->sync($definition);
        $this->api('other-token', $other);
        $this->withToken('other-token')->getJson($url)->assertForbidden();
    }

    public function test_csv_uses_approved_payload_and_escapes_formulas(): void
    {
        $entry = $this->entry();
        $entry = app(ReviewService::class)->act($entry, $this->editor, $entry->lock_version, 'saved', array_replace($entry->working_payload, ['title' => '=SUM(1,1)', 'topics' => ['election-violence']]));
        $entry = app(ReviewService::class)->act($entry, $this->editor, $entry->lock_version, 'approved');
        $url = $this->api().'.csv';
        $csv = $this->withToken('test-token')->get($url)->assertOk()->streamedContent();
        $this->assertStringContainsString("'=SUM(1,1)", $csv);
        $this->assertStringContainsString('election-violence', $csv);
        $this->assertStringNotContainsString('raw_payload', $csv);
    }

    public function test_registry_preserves_operational_activation_and_disables_changed_sources(): void
    {
        $this->project->update(['is_active' => true]);
        $source = $this->project->sources()->where('slug', 'punch')->first();
        $source->update(['is_enabled' => true, 'health' => 'healthy']);
        $definition = json_decode(file_get_contents(base_path('projects/election-issues-2027.json')), true, flags: JSON_THROW_ON_ERROR);
        app(ProjectRegistry::class)->sync($definition);
        $this->assertTrue($source->fresh()->is_enabled);
        $definition['sources'][0]['feed_url'] .= '?changed=1';
        app(ProjectRegistry::class)->sync($definition);
        $this->assertFalse($source->fresh()->is_enabled);
        $this->assertTrue($this->project->fresh()->is_active);
    }

    public function test_dispatch_respects_pause_and_does_not_duplicate_active_runs(): void
    {
        Queue::fake();
        $dispatcher = app(CollectionDispatcher::class);
        $this->assertSame(0, $dispatcher->dispatch($this->project));
        $this->run->update(['status' => 'completed']);
        $this->project->update(['is_active' => true]);
        $this->project->sources()->where('slug', 'punch')->first()->update(['is_enabled' => true]);
        $this->assertSame(1, $dispatcher->dispatch($this->project));
        $this->assertSame(0, $dispatcher->dispatch($this->project));
        Queue::assertPushed(CollectSource::class, 1);
    }

    public function test_a_busy_scraper_slot_preserves_source_enablement(): void
    {
        $source = $this->run->source;
        $source->update(['is_enabled' => true]);
        $lock = Cache::lock('prism:scraper-slot', 60);
        $lock->get();
        try {
            $this->artisan('prism:test-source', ['project' => $this->project->slug, 'source' => $source->slug, '--enable' => true])->assertFailed();
            $this->assertTrue($source->fresh()->is_enabled);
        } finally {
            $lock->release();
        }
    }

    public function test_fair_turns_and_expired_projects(): void
    {
        Queue::fake();
        $this->run->update(['status' => 'completed']);
        $other = app(ProjectRegistry::class)->sync(json_decode(file_get_contents(base_path('projects/security-observatory.json')), true));
        foreach ([$this->project, $other] as $project) {
            $project->update(['is_active' => true]);
            $project->sources()->limit(2)->update(['is_enabled' => true]);
        }
        $dispatcher = app(CollectionDispatcher::class);
        $dispatcher->tick();
        $first = CollectionRun::where('status', 'queued')->sole();
        $first->update(['status' => 'completed']);
        $dispatcher->tick();
        $second = CollectionRun::where('status', 'queued')->sole();
        $this->assertNotEquals($first->project_id, $second->project_id);
        $second->project->update(['collection_deadline' => now()->subMinute()]);
        (new CollectSource($second->id))->handle($this->mock(ScraperRunner::class), app(EntryIngestor::class));
        $this->assertSame('cancelled', $second->fresh()->status);
        $dispatcher->tick();
        $this->assertFalse($second->project->runs()->where('status', 'waiting')->exists());
    }

    public function test_archive_checkpoint_survives_partial_extraction_and_advances_after_retry(): void
    {
        $this->project->update(['is_active' => true]);
        $source = $this->run->source;
        $source->update(['is_enabled' => true, 'configuration' => $source->configuration + ['archive_urls' => ['https://punchng.com/archive/']]]);
        $this->run->update(['kind' => 'archive']);
        $url = 'https://punchng.com/election-sample/';
        $runner = $this->mock(ScraperRunner::class);
        $runner->shouldReceive('run')->twice()->andReturn(
            ['items' => [], 'errors' => [['url' => $url, 'error' => 'Temporary failure']], 'remaining' => [$url], 'skipped' => 0],
            ['items' => [$this->payload()], 'errors' => [], 'remaining' => [], 'skipped' => 0]
        );
        (new CollectSource($this->run->id))->handle($runner, app(EntryIngestor::class));
        $this->assertSame('blocked', $source->fresh()->archive_progress['status']);
        $this->assertSame([$url], $source->fresh()->archive_progress['remaining']);
        $retry = $this->run->replicate();
        $retry->status = 'queued';
        $retry->save();
        (new CollectSource($retry->id))->handle($runner, app(EntryIngestor::class));
        $this->assertSame('traversed', $source->fresh()->archive_progress['status']);
        $this->assertSame(1, $source->fresh()->archive_progress['page']);
    }

    public function test_job_cancels_paused_project_and_runs_enabled_project(): void
    {
        $runner = $this->mock(ScraperRunner::class);
        (new CollectSource($this->run->id))->handle($runner, app(EntryIngestor::class));
        $this->assertSame('cancelled', $this->run->fresh()->status);
        $this->project->update(['is_active' => true]);
        $this->run->source->update(['is_enabled' => true]);
        $this->run->update(['status' => 'queued']);
        $runner->shouldReceive('run')->once()->andReturn(['items' => [$this->payload()], 'skipped' => 2, 'errors' => []]);
        (new CollectSource($this->run->id))->handle($runner, app(EntryIngestor::class));
        $this->assertSame('completed', $this->run->fresh()->status);
        $this->assertSame(1, $this->run->fresh()->collected);
    }

    public function test_editor_pages_render_and_api_credentials_are_admin_only(): void
    {
        $entry = $this->entry();
        $this->actingAs($this->editor);
        $workspace = '/admin/workspaces/'.$this->project->slug;
        $this->get('/admin')->assertRedirect('/admin/projects');
        foreach (['/admin/projects', $workspace, $workspace.'/entries', $workspace.'/sources', $workspace.'/collection-runs', $workspace.'/entries/'.$entry->id.'/edit', $workspace.'/exports', $workspace.'/project-scope'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get($workspace.'/api-credentials')->assertForbidden();
        $this->get('/exports/'.$this->project->slug)->assertOk();
        $this->editor->role = 'admin';
        $this->editor->save();
        $this->get($workspace.'/api-credentials')->assertOk();
    }

    public function test_review_screen_can_save_and_publish_without_losing_source_text(): void
    {
        $entry = $this->entry();
        $this->actingAs($this->editor);
        Filament::setCurrentPanel(Filament::getPanel('project'));
        Filament::setTenant($this->project);
        Filament::bootCurrentPanel();
        Livewire::test(EditEntry::class, ['record' => $entry->id])
            ->fillForm(['working_payload.title' => 'Reviewed headline', 'working_payload.topics' => ['election-technology']])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Reviewed headline', $entry->fresh()->working_payload['title']);
        $this->assertSame('Captured source text.', $entry->fresh()->working_payload['body']);
        $this->assertNull($entry->fresh()->published_payload);
    }

    public function test_approve_action_publishes_saved_form_and_retains_internal_notes(): void
    {
        $entry = $this->entry();
        $this->actingAs($this->editor);
        Filament::setCurrentPanel(Filament::getPanel('project'));
        Filament::setTenant($this->project);
        Filament::bootCurrentPanel();
        Livewire::test(EditEntry::class, ['record' => $entry->id])
            ->fillForm(['working_payload.title' => 'Published headline', 'working_payload.topics' => ['election-technology'], 'review_notes' => 'Internal verification note'])
            ->callAction('approve')->assertHasNoFormErrors();
        $this->assertSame('Published headline', $entry->fresh()->published_payload['title']);
        $this->assertSame('Internal verification note', $entry->fresh()->review_notes);
    }

    public function test_failed_sample_does_not_persist_temporary_scraper_limits(): void
    {
        $source = $this->project->sources()->where('slug', 'punch')->first();
        $configuration = $source->configuration;
        $runner = $this->mock(ScraperRunner::class);
        $runner->shouldReceive('run')->once()->withArgs(fn ($source, $probe) => $probe === true)->andReturn(['items' => [], 'errors' => [], 'skipped' => 0]);
        $runner->shouldReceive('run')->once()->withArgs(fn ($source) => $source->configuration['limit'] === 3)->andThrow(new \RuntimeException('Source unavailable'));
        $this->artisan('prism:test-source', ['project' => $this->project->slug, 'source' => 'punch', '--sample' => true])->assertExitCode(1);
        $this->assertEquals($configuration, $source->fresh()->configuration);
        $this->assertFalse($source->fresh()->is_enabled);
    }

    public function test_inactive_users_cannot_review_or_enter_panel(): void
    {
        $entry = $this->entry();
        $this->editor->is_active = false;
        $this->editor->save();
        $this->actingAs($this->editor)->get('/admin')->assertForbidden();
        $this->expectException(HttpException::class);
        app(ReviewService::class)->act($entry, $this->editor, $entry->lock_version, 'saved', $entry->working_payload);
    }
}
