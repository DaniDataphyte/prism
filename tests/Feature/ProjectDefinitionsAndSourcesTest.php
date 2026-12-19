<?php

namespace Tests\Feature;

use App\Exceptions\ScraperException;
use App\Filament\Resources\Entries\Pages\EditEntry;
use App\Filament\Resources\Sources\Pages\ListSources;
use App\Models\CollectionRun;
use App\Models\Project;
use App\Models\ProjectRole;
use App\Models\Source;
use App\Models\SourceRequest;
use App\Models\User;
use App\Services\CollectionDispatcher;
use App\Services\EntryIngestor;
use App\Services\ProjectRegistry;
use App\Services\ReviewService;
use App\Services\ScraperRunner;
use App\Services\SourceManagement;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ProjectDefinitionsAndSourcesTest extends TestCase
{
    use DatabaseTransactions;

    private array $definition;

    private Project $project;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.connections.mysql.database') !== 'prism_testing') {
            throw new \RuntimeException('Use the dedicated MySQL test database.');
        }
        $this->definition = json_decode(file_get_contents(base_path('projects/election-issues-2027.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->project = app(ProjectRegistry::class)->sync($this->definition);
        $this->editor = User::factory()->create();
        $this->editor->projects()->attach($this->project, ['project_role_id' => ProjectRole::where('name', 'Editor')->value('id')]);
    }

    private function panel(): void
    {
        $this->actingAs($this->editor);
        Filament::setCurrentPanel(Filament::getPanel('project'));
        Filament::setTenant($this->project);
        Filament::bootCurrentPanel();
    }

    public function test_definition_import_is_idempotent_and_preserves_editor_state(): void
    {
        $source = $this->project->sources()->where('slug', 'punch')->first();
        $source->update(['is_enabled' => true]);
        $service = app(SourceManagement::class);
        $service->saveDetails($this->project, $source, $this->editor, ['name' => 'Corrected outlet name', 'editor_notes' => 'Reviewed by editor']);
        $service->pause($this->project, $source, $this->editor);
        $this->project->update(['is_active' => true]);
        app(ProjectRegistry::class)->sync($this->definition);
        $this->assertSame(1, DB::table('project_definitions')->count());
        $this->definition['fields'][] = ['key' => 'new_field', 'label' => 'New field', 'type' => 'text'];
        app(ProjectRegistry::class)->sync($this->definition);
        $this->assertSame(2, DB::table('project_definitions')->count());
        $source->refresh();
        $this->assertSame('Corrected outlet name', $source->name);
        $this->assertSame('Reviewed by editor', $source->editor_notes);
        $this->assertTrue($source->paused_by_editor);
        $this->assertTrue($source->is_enabled);
        $this->assertTrue($this->project->fresh()->is_active);
        $this->assertSame(2, $source->events()->count());
    }

    public function test_collection_method_configuration_is_imported_and_actual_method_is_recorded(): void
    {
        $this->definition['sources'][0]['adapter'] = 'feed_content';
        $this->definition['sources'][0]['fallbacks'] = ['rss', 'browser'];
        $this->definition['sources'][0]['listing_urls'] = ['https://punchng.com'];
        app(ProjectRegistry::class)->sync($this->definition);
        $source = $this->project->sources()->where('slug', 'punch')->first();
        $this->assertSame('feed_content', $source->configuration['adapter']);
        $this->assertSame(['rss', 'browser'], $source->configuration['fallbacks']);
        $attempts = [['method' => 'feed_content', 'status' => 'failed'], ['method' => 'rss', 'status' => 'passed']];
        $runner = $this->mock(ScraperRunner::class);
        $runner->shouldReceive('run')->once()->withArgs(fn ($source, $probe) => $probe === true)->andReturn(['items' => [], 'errors' => [], 'skipped' => 0, 'mode' => 'feed_content']);
        $runner->shouldReceive('run')->once()->withArgs(fn ($source) => $source->configuration['limit'] === 3)->andReturn(['items' => [['title' => 'Sample']], 'errors' => [], 'skipped' => 0, 'mode' => 'rss', 'attempts' => $attempts]);
        $this->artisan('prism:test-source', ['project' => $this->project->slug, 'source' => 'punch', '--sample' => true])->assertExitCode(0);
        $this->assertSame('rss', $source->fresh()->last_method);
        $this->assertEquals($attempts, $source->fresh()->last_diagnostics);
        $this->assertFalse($source->fresh()->is_enabled);
    }

    public function test_failed_browser_attempts_are_saved_as_diagnostics(): void
    {
        $attempts = [['method' => 'rss', 'status' => 'failed', 'error' => 'HTTP 403'], ['method' => 'browser', 'status' => 'failed', 'error' => 'Website browser challenge remains']];
        $runner = $this->mock(ScraperRunner::class);
        $runner->shouldReceive('run')->once()->andThrow(new ScraperException('Website browser challenge remains', $attempts));
        $this->artisan('prism:test-source', ['project' => $this->project->slug, 'source' => 'punch'])->assertExitCode(1);
        $source = $this->project->sources()->where('slug', 'punch')->first();
        $this->assertSame('failed', $source->health);
        $this->assertEquals($attempts, $source->last_diagnostics);
        $this->assertFalse($source->is_enabled);
    }

    public function test_invalid_definition_does_not_partially_import_other_files(): void
    {
        $path = storage_path('framework/testing/definitions-'.uniqid());
        File::ensureDirectoryExists($path);
        try {
            $good = $this->definition;
            $good['slug'] = 'valid-new-project';
            File::put($path.'/a.json', json_encode($good));
            File::put($path.'/b.json', '{"schema_version": 1}');
            $this->artisan('prism:sync-projects', ['--path' => $path])->assertExitCode(1);
            $this->assertFalse(Project::where('slug', 'valid-new-project')->exists());
        } finally {
            File::deleteDirectory($path);
        }
    }

    public function test_project_specific_fields_drive_ingestion_review_validation_and_exports_from_db(): void
    {
        $this->definition['fields'][] = ['key' => 'amount', 'label' => 'Amount reported', 'type' => 'number', 'collect' => true, 'required' => true, 'min' => 0];
        $this->definition['fields'][] = ['key' => 'verified', 'label' => 'Evidence verified', 'type' => 'boolean'];
        $this->definition['fields'][] = ['key' => 'coverage', 'label' => 'Coverage level', 'type' => 'select', 'required' => true, 'options' => ['local' => 'Local', 'national' => 'National']];
        $path = storage_path('framework/testing/definitions-'.uniqid());
        File::ensureDirectoryExists($path);
        File::put($path.'/project.json', json_encode($this->definition));
        $this->artisan('prism:sync-projects', ['--path' => $path])->assertExitCode(0);
        File::deleteDirectory($path); // Screens and validation must keep working without the defining file.
        $this->project->refresh();
        $run = CollectionRun::create(['project_id' => $this->project->id, 'source_id' => $this->project->sources()->where('slug', 'punch')->value('id'), 'config_version' => $this->project->config_version]);
        app(EntryIngestor::class)->ingest($run, ['source_url' => 'https://punchng.com/custom-fields', 'title' => 'Custom project record', 'published_at' => '2026-09-01T10:00:00Z', 'summary' => 'A verified summary', 'amount' => '2500', 'coverage' => 'national']);
        $entry = $this->project->entries()->firstOrFail();
        $this->assertSame(2500, $entry->raw_payload['amount']);
        $this->assertArrayNotHasKey('coverage', $entry->raw_payload);
        try {
            app(ReviewService::class)->act($entry, $this->editor, $entry->lock_version, 'approved');
            $this->fail('Missing required project field must prevent publication.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('coverage', $e->errors());
        }
        $this->panel();
        Livewire::test(EditEntry::class, ['record' => $entry->id])->assertSee('Amount reported')->assertSee('Evidence verified')->assertSee('Coverage level')
            ->fillForm(['working_payload.coverage' => 'national', 'working_payload.verified' => false, 'working_payload.topics' => ['election-technology']])
            ->callAction('approve')->assertHasNoFormErrors();
        $entry->refresh();
        $this->assertSame(2500, $entry->published_payload['amount']);
        $this->assertFalse($entry->published_payload['verified']);
        $this->assertSame('national', $entry->published_payload['coverage']);
        $csv = $this->get('/exports/'.$this->project->slug)->assertOk()->streamedContent();
        $this->assertStringContainsString('amount', $csv);
        $this->assertStringContainsString('2500', $csv);
        $this->assertStringContainsString('false', $csv);
        $this->assertStringContainsString('national', $csv);
    }

    public function test_editors_can_suggest_sources_and_corrections_without_activating_them(): void
    {
        $this->panel();
        $before = $this->project->sources()->count();
        Livewire::test(ListSources::class)->callAction('add', data: ['name' => 'Suggested outlet', 'proposed_url' => 'https://example.com', 'notes' => 'Relevant reporting for this project'])->assertHasNoActionErrors();
        $this->assertSame($before, $this->project->sources()->count());
        $request = $this->project->sourceRequests()->firstOrFail();
        $this->assertSame('pending', $request->status);
        $source = $this->project->sources()->where('slug', 'punch')->first();
        $original = $source->configuration;
        Livewire::test(ListSources::class)->callTableAction('correction', $source, data: ['proposed_url' => 'https://punchng.com', 'feed_url' => 'https://punchng.com/updated-feed', 'notes' => 'Feed address has changed'])->assertHasNoActionErrors();
        $this->assertEquals($original, $source->fresh()->configuration);
        $this->assertFalse($source->fresh()->is_enabled);
        $this->assertSame(2, $this->project->sourceRequests()->count());
    }

    public function test_source_review_updates_only_editor_owned_metadata(): void
    {
        $this->panel();
        $source = $this->project->sources()->where('slug', 'punch')->first();
        $original = $source->configuration;
        Livewire::test(ListSources::class)->callTableAction('review', $source, data: ['name' => 'Editorial outlet name', 'editor_notes' => 'Check political coverage', 'is_enabled' => true])->assertHasNoActionErrors();
        $source->refresh();
        $this->assertSame('Editorial outlet name', $source->name);
        $this->assertSame('The Punch', $source->getRawOriginal('name'));
        $this->assertEquals($original, $source->configuration);
        $this->assertFalse($source->is_enabled);
    }

    public function test_source_review_accepts_a_feed_correction_without_changing_active_collection(): void
    {
        $this->panel();
        $source = $this->project->sources()->where('slug', 'punch')->first();
        $configuration = $source->configuration;
        $corrected = 'https://rss.punchng.com/v1/category/politics';
        $data = ['name' => $source->name, 'feed_url' => $corrected, 'editor_notes' => 'Use the politics feed.'];
        Livewire::test(ListSources::class)->callTableAction('review', $source, data: $data)->assertHasNoActionErrors();
        $source->refresh();
        $this->assertEquals($configuration, $source->configuration);
        $this->assertFalse($source->is_enabled);
        $request = $source->pendingFeedCorrection();
        $this->assertSame($corrected, $request->feed_url);
        $this->assertSame($this->editor->id, $request->user_id);
        $this->assertSame('pending', $request->status);
        Livewire::test(ListSources::class)->callTableAction('review', $source, data: $data)->assertHasNoActionErrors();
        $this->assertSame(1, $this->project->sourceRequests()->count());
    }

    public function test_source_review_accepts_a_website_correction_without_changing_active_urls(): void
    {
        $this->panel();
        $source = $this->project->sources()->where('slug', 'punch')->first();
        $configuration = $source->configuration;
        $data = ['name' => $source->name, 'website_url' => 'https://www.punchng.com', 'feed_url' => $configuration['feed_url'], 'editor_notes' => 'Corrected website address.'];
        Livewire::test(ListSources::class)->callTableAction('review', $source, data: $data)->assertHasNoActionErrors();
        $source->refresh();
        $this->assertSame('https://punchng.com', $source->url);
        $this->assertEquals($configuration, $source->configuration);
        $request = $source->pendingWebsiteCorrection();
        $this->assertSame($data['website_url'], $request->proposed_url);
        $this->assertNull($request->feed_url);
        $this->assertSame('pending', $request->status);
        Livewire::test(ListSources::class)->callTableAction('review', $source, data: $data)->assertHasNoActionErrors();
        $this->assertSame(1, $this->project->sourceRequests()->count());
    }

    public function test_invalid_feed_correction_does_not_save_partial_source_changes(): void
    {
        $this->panel();
        $source = $this->project->sources()->where('slug', 'punch')->first();
        Livewire::test(ListSources::class)->callTableAction('review', $source, data: ['name' => 'Must not save', 'feed_url' => 'not-a-url', 'editor_notes' => 'Invalid feed'])
            ->assertHasActionErrors(['feed_url']);
        $this->assertSame('The Punch', $source->fresh()->name);
        $this->assertSame(0, $this->project->sourceRequests()->count());
    }

    public function test_editor_pause_prevents_dispatch_and_survives_schema_import(): void
    {
        Queue::fake();
        $this->project->update(['is_active' => true]);
        $source = $this->project->sources()->where('slug', 'punch')->first();
        $source->update(['is_enabled' => true]);
        app(SourceManagement::class)->pause($this->project, $source, $this->editor);
        $this->assertSame(0, app(CollectionDispatcher::class)->dispatch($this->project));
        app(ProjectRegistry::class)->sync($this->definition);
        $this->assertTrue($source->fresh()->paused_by_editor);
        app(SourceManagement::class)->pause($this->project, $source, $this->editor, false);
        $this->assertSame(1, app(CollectionDispatcher::class)->dispatch($this->project));
    }

    public function test_source_requests_are_project_scoped(): void
    {
        $definition = $this->definition;
        $definition['slug'] = 'other-project';
        $other = app(ProjectRegistry::class)->sync($definition);
        SourceRequest::create(['project_id' => $other->id, 'user_id' => $this->editor->id, 'kind' => 'addition', 'name' => 'Private other request', 'notes' => 'Other scope']);
        $this->panel();
        $this->get('/admin/workspaces/'.$this->project->slug.'/source-requests')->assertOk()->assertDontSee('Private other request');
        $source = Source::withoutGlobalScopes()->where('project_id', $other->id)->firstOrFail();
        $this->expectException(HttpException::class);
        app(SourceManagement::class)->saveDetails($this->project, $source, $this->editor, ['name' => 'Wrong project']);
    }

    public function test_unchecked_source_cannot_resolve_a_suggestion_or_resume(): void
    {
        $request = app(SourceManagement::class)->request($this->project, $this->editor, 'addition', ['name' => 'Proposed source', 'proposed_url' => 'https://example.com', 'notes' => 'Please test']);
        $this->artisan('prism:source-requests', ['project' => $this->project->slug, '--resolve' => $request->id, '--source' => 'punch', '--note' => 'Checked'])->assertExitCode(1);
        $this->assertSame('pending', $request->fresh()->status);
        $source = $this->project->sources()->where('slug', 'punch')->first();
        app(SourceManagement::class)->pause($this->project, $source, $this->editor);
        $this->expectException(HttpException::class);
        app(SourceManagement::class)->pause($this->project, $source, $this->editor, false);
    }
}
