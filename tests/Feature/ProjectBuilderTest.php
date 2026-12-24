<?php

namespace Tests\Feature;

use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Models\CollectionRun;
use App\Models\LibrarySource;
use App\Models\Project;
use App\Models\SourceType;
use App\Models\User;
use App\Services\EntryIngestor;
use App\Services\ProjectBuilder;
use App\Services\PublishedEntries;
use App\Services\ReviewService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ProjectBuilderTest extends TestCase
{
    use DatabaseTransactions;

    private function settings(): array
    {
        return ['template' => 'article-v1', 'entry_unit' => 'One report', 'name' => 'Price monitor', 'slug' => 'price-builder-test',
            'description' => 'Reports on retail prices', 'starts_on' => '2026-01-01',
            'custom' => [
                ['key' => 'price', 'label' => 'Price', 'type' => 'number', 'unit' => 'NGN', 'integer' => true, 'min' => 0, 'required' => true, 'default_value' => '15', 'export' => true],
                ['key' => 'private_note', 'label' => 'Source headline', 'type' => 'text', 'collect' => true, 'map_from' => 'title', 'export' => false],
            ]];
    }

    public function test_admin_can_build_and_use_a_paused_workspace_through_the_directory(): void
    {
        $admin = User::factory()->create(['role' => 'source_admin']);
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');
        $source = LibrarySource::create(['slug' => 'builder-test', 'name' => 'Example News', 'source_type_id' => SourceType::firstOrCreate(['name' => 'News outlet'])->id, 'draft' => [], 'certified' => ['adapter' => 'rss', 'url' => 'https://example.test', 'feed_url' => 'https://example.test/rss', 'allowed_hosts' => ['example.test']]]);
        Livewire::test(ListProjects::class)->mountAction('createProject')
            ->fillForm($this->settings() + ['sources' => [$source->id]])
            ->callMountedAction()->assertHasNoActionErrors();
        $project = Project::whereSlug('price-builder-test')->firstOrFail();
        $this->assertFalse($project->is_active);
        $this->assertTrue($admin->canAccessTenant($project));
        $run = CollectionRun::create(['project_id' => $project->id, 'source_id' => $project->sources()->sole()->id, 'config_version' => $project->config_version]);
        app(EntryIngestor::class)->ingest($run, ['source_url' => 'https://example.test/prices', 'published_at' => '2026-02-01', 'title' => 'Weekly prices']);
        $entry = $project->entries()->sole();
        $this->assertSame('Weekly prices', $entry->working_payload['private_note']);
        $entry = app(ReviewService::class)->act($entry, $admin, $entry->lock_version, 'approved');
        $published = app(PublishedEntries::class);
        foreach ([true, false] as $all) {
            $data = $published->serialize($entry, $all, $project)['data'];
            $this->assertArrayNotHasKey('private_note', $data);
            $this->assertEquals(15, $data['price']);
        }
        $csv = $this->get('/exports/'.$project->slug)->assertOk()->streamedContent();
        $this->assertStringContainsString('price', $csv);
        $this->assertStringNotContainsString('private_note', $csv);
        $copy = app(ProjectBuilder::class)->create($admin, array_replace($this->settings(), ['slug' => 'copied-builder-test', 'template' => 'blank', 'reuse' => [$project->id.'.price'], 'custom' => []]));
        $this->assertEquals($project->field_schema[5], $copy->field_schema[2]);
        $this->expectException(ValidationException::class);
        app(ProjectBuilder::class)->create($admin, $this->settings());
    }

    public function test_workspace_address_follows_the_name_until_customised(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'source_admin']));
        Filament::setCurrentPanel('admin');
        Livewire::test(ListProjects::class)->mountAction('createProject')
            ->set('mountedActions.0.data.name', '2027 Election Monitor')
            ->assertSet('mountedActions.0.data.slug', 'project-2027-election-monitor')
            ->set('mountedActions.0.data.slug', 'My Custom Address')
            ->assertSet('mountedActions.0.data.slug', 'my-custom-address')
            ->set('mountedActions.0.data.name', 'Updated project')
            ->assertSet('mountedActions.0.data.slug', 'my-custom-address');
    }

    public function test_bulk_source_selection_combines_types_and_excludes_ineligible_sources(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'source_admin']));
        Filament::setCurrentPanel('admin');
        $type = SourceType::create(['name' => 'Bulk selection test']);
        $other = SourceType::create(['name' => 'Other selection test']);
        $ids = [];
        foreach (['one', 'two', 'pending', 'suspended', 'other'] as $name) {
            $source = LibrarySource::create(['name' => $name, 'slug' => 'bulk-'.$name, 'draft' => [],
                'source_type_id' => $name === 'other' ? $other->id : $type->id,
                'certified' => $name === 'pending' ? null : ['url' => 'https://example.test'],
                'suspended' => $name === 'suspended']);
            $ids[$name] = (string) $source->id;
        }
        $form = Livewire::test(ListProjects::class)->mountAction('createProject')
            ->set('mountedActions.0.data.source_batch', (string) $type->id)
            ->assertSet('mountedActions.0.data.sources', [$ids['one'], $ids['two']])
            ->set('mountedActions.0.data.source_batch', 'all');
        $selected = $form->get('mountedActions.0.data.sources');
        $this->assertContains($ids['other'], $selected);
        $this->assertNotContains($ids['pending'], $selected);
        $this->assertNotContains($ids['suspended'], $selected);
        $this->assertSame($selected, array_unique($selected));
    }

    public function test_editor_cannot_create_projects(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        Filament::setCurrentPanel('admin');
        Livewire::test(ListProjects::class)->assertActionHidden('createProject');
        $this->expectException(HttpException::class);
        app(ProjectBuilder::class)->create($user, $this->settings());
    }
}
