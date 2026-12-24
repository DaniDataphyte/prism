<?php

namespace Tests\Feature;

use App\Filament\Access\ManageRoles;
use App\Filament\Access\ManageUsers;
use App\Filament\Pages\CollectionCoverage;
use App\Models\Entry;
use App\Models\ProjectRole;
use App\Models\User;
use App\Notifications\WorkspaceInvitation;
use App\Services\ProjectRegistry;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectAccessTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_can_assign_and_revoke_different_roles_across_workspaces(): void
    {
        Notification::fake();
        $registry = app(ProjectRegistry::class);
        $election = $registry->sync(json_decode(file_get_contents(base_path('projects/election-issues-2027.json')), true));
        $security = $registry->sync(json_decode(file_get_contents(base_path('projects/security-observatory.json')), true));
        $source = $security->sources()->firstOrFail();
        $entry = Entry::create([
            'project_id' => $security->id, 'source_id' => $source->id, 'config_version' => $security->config_version,
            'source_url' => 'https://example.test/report', 'url_hash' => hash('sha256', 'example'),
            'content_hash' => hash('sha256', 'content'), 'title' => 'Security report', 'collected_at' => now(),
            'raw_payload' => [], 'working_payload' => [],
        ]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $this->get('/admin/users')->assertOk();
        Livewire::test(ManageRoles::class)->callAction('create', data: ['name' => 'Reader', 'permissions' => []])->assertHasNoActionErrors();
        Livewire::test(ManageRoles::class)->callAction('create', data: ['name' => 'Analyst', 'permissions' => ['export']])->assertHasNoActionErrors();
        $reader = ProjectRole::where('name', 'Reader')->firstOrFail();
        $analyst = ProjectRole::where('name', 'Analyst')->firstOrFail();
        $data = ['name' => 'Workspace member', 'email' => 'member@example.test', 'is_active' => true, 'assignments' => [
            ['project_id' => $election->id, 'project_role_id' => $reader->id],
            ['project_id' => $security->id, 'project_role_id' => $analyst->id],
        ]];
        Livewire::test(ManageUsers::class)->callAction('create', data: $data)->assertHasNoActionErrors();
        $user = User::whereEmail($data['email'])->firstOrFail();
        Notification::assertSentTo($user, WorkspaceInvitation::class);
        $this->assertTrue($user->canAccessTenant($election));
        $this->assertFalse($user->allowsProject($election, 'export'));
        $this->assertTrue($user->allowsProject($security, 'export'));
        $this->assertFalse($user->allowsProject($security, 'collection'));
        array_shift($data['assignments']);
        Livewire::test(ManageUsers::class)->callTableAction('edit', $user, data: $data)->assertHasNoActionErrors();
        $this->flushSession();
        $this->actingAs($user->fresh());
        $this->get('/admin/projects')->assertOk()->assertSee($security->name)->assertDontSee($election->name);
        $this->get('/admin/workspaces/'.$election->slug)->assertNotFound();
        $this->get('/exports/'.$election->slug)->assertForbidden();
        $this->get('/exports/'.$security->slug)->assertOk();
        $this->get('/admin/users')->assertForbidden();
        $this->get(ManageRoles::getUrl(panel: 'admin'))->assertForbidden();
        $this->get('/admin/workspaces/'.$security->slug)->assertOk()->assertDontSee('Collect now');
        $workspace = '/admin/workspaces/'.$security->slug;
        $this->get($workspace.'/entries/'.$entry->id)->assertOk();
        $this->get($workspace.'/entries/'.$entry->id.'/edit')->assertForbidden();
        Filament::setCurrentPanel('project');
        Filament::setTenant($security);
        Livewire::test(CollectionCoverage::class)->call('retryDay', '2026-12-18')->assertForbidden();
        $this->assertFalse($user->allowsProject($security, 'sources'));
        $this->assertFalse($user->allowsProject($security, 'publish'));

    }
}
