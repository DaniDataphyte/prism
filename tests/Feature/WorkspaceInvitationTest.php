<?php

namespace Tests\Feature;

use App\Filament\Access\ManageUsers;
use App\Filament\Access\SetPassword;
use App\Models\User;
use App\Notifications\WorkspaceInvitation;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\TestCase;

class WorkspaceInvitationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
    }

    public function test_existing_user_can_set_a_password_with_the_latest_invitation(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $page = Livewire::test(ManageUsers::class);
        $page->callTableAction('resendInvitation', $user)->assertNotified('Invitation sent');
        $first = Notification::sent($user, WorkspaceInvitation::class)->first();
        parse_str(parse_url($first->url, PHP_URL_QUERY), $old);
        $this->travel(61)->seconds();
        $page->callTableAction('resendInvitation', $user)->assertNotified('Invitation sent');
        $latest = Notification::sent($user, WorkspaceInvitation::class)->last();
        parse_str(parse_url($latest->url, PHP_URL_QUERY), $new);
        $this->assertFalse(Password::broker()->tokenExists($user, $old['token']));
        $this->assertTrue(Password::broker()->tokenExists($user, $new['token']));
        $this->travel($latest->expiresInMinutes + 1)->minutes(function () use ($user, $new) {
            $this->assertFalse(Password::broker()->tokenExists($user, $new['token']));
        });
        auth()->logout();
        $this->get($latest->url)->assertOk();
        Livewire::test(SetPassword::class, ['token' => $new['token'], 'email' => $user->email])
            ->fillForm(['password' => 'my chosen password', 'passwordConfirmation' => 'my chosen password'])
            ->call('resetPassword')->assertHasNoFormErrors()->assertRedirect();
        $this->assertTrue(Hash::check('my chosen password', $user->fresh()->password));
        $this->assertFalse(Password::broker()->tokenExists($user, $new['token']));
    }

    public function test_account_survives_mail_failure_and_inactive_users_are_skipped(): void
    {
        config(['mail.default' => 'unavailable-test-mailer']);
        $data = ['name' => 'Invited editor', 'email' => 'invited@example.test', 'is_active' => true, 'assignments' => []];
        Livewire::test(ManageUsers::class)->callAction('create', data: $data)
            ->assertHasNoActionErrors()->assertNotified('Invitation could not be sent');
        $this->assertDatabaseHas('users', ['email' => $data['email'], 'is_active' => true]);
        Notification::fake();
        $data['email'] = 'inactive@example.test';
        $data['is_active'] = false;
        Livewire::test(ManageUsers::class)->callAction('create', data: $data)->assertHasNoActionErrors()
            ->assertTableActionHidden('resendInvitation', User::whereEmail($data['email'])->firstOrFail());
        Notification::assertNothingSent();
    }
}
