<?php

namespace Tests\Feature;

use App\Filament\Access\ManageUsers;
use App\Filament\Access\SourceLibraryPage;
use App\Filament\Pages\ProjectReports;
use App\Models\LibrarySource;
use App\Models\ProjectRole;
use App\Models\Source;
use App\Models\SourceType;
use App\Models\User;
use App\Services\ProjectRegistry;
use App\Services\ScraperRunner;
use App\Services\SourceLibrary;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SourceLibraryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_feedback_opens_in_a_source_specific_dialog(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $type = SourceType::firstOrFail();
        $source = LibrarySource::create(['name' => 'Sample outlet', 'slug' => 'sample-review', 'draft' => [], 'source_type_id' => $type->id, 'feedback' => 'Check the extraction before retesting.']);
        $empty = LibrarySource::create(['name' => 'Other outlet', 'slug' => 'sample-empty', 'draft' => [], 'source_type_id' => $type->id]);
        $page = Livewire::test(SourceLibraryPage::class)->assertSee('View feedback')->assertDontSee($source->feedback);
        $this->assertTrue($page->instance()->getTable()->getColumn('feedback')->record($empty)->isClickDisabled());
        $page->mountTableAction('viewFeedback', $source->getKey())->assertMountedActionModalSee(['Feedback for Sample outlet', $source->feedback]);
    }

    public function test_revision_requires_a_matching_test_and_assignment_preserves_project_scope(): void
    {
        $definition = json_decode(file_get_contents(base_path('projects/security-observatory.json')), true);
        $project = app(ProjectRegistry::class)->sync($definition);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');
        $this->get('/admin/source-library')->assertOk();
        Livewire::test(SourceLibraryPage::class)->callAction('submit', data: ['name' => 'Test agency', 'url' => 'https://example.org', 'feed_url' => 'https://example.org/feed', 'source_type_id' => SourceType::firstOrFail()->id, 'tags' => []])->assertHasNoActionErrors();
        $item = LibrarySource::whereSlug('test-agency')->firstOrFail();
        $service = app(SourceLibrary::class);
        $this->mock(ScraperRunner::class)->shouldReceive('run')->once()->andReturn(['items' => [['source_url' => 'https://example.org/article', 'title' => 'Report', 'published_at' => '2026-12-01', 'body' => 'Evidence']], 'errors' => []]);
        $service->test($item, $admin);
        $item->refresh();
        $this->assertTrue($item->test_result['passed']);
        $service->certify($item, $admin, $item->test_result['hash']);
        $service->attach($item, $project, $admin);
        $binding = Source::where('project_id', $project->id)->whereSlug($item->slug)->firstOrFail();
        $this->assertEquals($definition['keywords'], $binding->configuration['keywords']);
        $this->assertTrue($binding->is_enabled);
        $item->update(['draft' => array_replace($item->draft, ['feed_url' => 'https://example.org/changed'])]);
        $this->expectException(HttpException::class);
        $service->certify($item, $admin, $item->test_result['hash']);
    }

    public function test_certified_profile_preserves_icir_archive_selector(): void
    {
        $manifest = json_decode(file_get_contents(base_path('projects/election-issues-2027.json')), true);
        $source = collect($manifest['sources'])->firstWhere('slug', 'icir');
        $profile = ['url' => $source['url'], 'adapter' => 'rss', 'link_selector' => '.live a'];
        $config = app(SourceLibrary::class)->configuration($profile, $source);
        $this->assertSame($source['link_selector'], $config['archive_link_selector']);
        $this->assertSame('.live a', $config['link_selector']);
        $this->assertSame($source['archive_urls'], $config['archive_urls']);
    }

    public function test_supervisor_and_delegated_admin_have_distinct_permissions(): void
    {
        Notification::fake();
        $p = app(ProjectRegistry::class)->sync(json_decode(file_get_contents(base_path('projects/security-observatory.json')), true));
        $role = ProjectRole::firstOrFail();
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $admin = User::factory()->create(['role' => 'source_admin']);
        foreach ([$supervisor, $admin] as $u) {
            $u->projects()->attach($p, ['project_role_id' => $role->id]);
        }
        $this->actingAs($supervisor);
        $this->get('/admin/source-library')->assertForbidden();
        $this->get('/exports/'.$p->slug)->assertOk();
        $this->get('/exports/'.$p->slug.'?scope=all')->assertForbidden();
        $this->assertTrue($supervisor->allowsProject($p, 'report'));
        $this->assertFalse($supervisor->allowsProject($p, 'publish'));
        Filament::setCurrentPanel('project');
        Filament::setTenant($p);
        Livewire::test(ProjectReports::class)->callTableAction('report', data: ['title' => 'Weekly coverage', 'findings' => 'Review archive gaps.'])->assertHasNoActionErrors();
        $this->assertDatabaseHas('project_reports', ['user_id' => $supervisor->id, 'project_id' => $p->id, 'title' => 'Weekly coverage']);
        Filament::setTenant(null);
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');
        Livewire::test(ManageUsers::class)->callAction('create', data: ['name' => 'New editor', 'email' => 'assigned@example.test', 'is_active' => true, 'assignments' => [['project_id' => $p->id, 'project_role_id' => $role->id]]])->assertHasNoActionErrors();
        $this->assertSame('editor', User::whereEmail('assigned@example.test')->firstOrFail()->role);
    }
}
