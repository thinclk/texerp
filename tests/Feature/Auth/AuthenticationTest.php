<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Core\Actions\Users\ChangeUserStatus;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Livewire\Account\ChangePassword;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    private function login(string $identifier, ?string $password = null, array $extra = [])
    {
        return $this->post(route('core.auth.login.store'), [
            'identifier' => $identifier,
            'password' => $password ?? UserFactory::PASSWORD,
        ] + $extra);
    }

    public function test_login_page_is_shown_to_guests_and_there_is_no_registration(): void
    {
        $this->get(route('core.auth.login'))->assertOk()->assertSee('Username or email')->assertSee('Accounts are created by an administrator');
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertStatus(404);
    }

    public function test_guests_are_redirected_to_login_and_users_away_from_it(): void
    {
        $this->get(route('core.home'))->assertRedirect(route('core.auth.login'));
        $this->get('/admin/users')->assertRedirect(route('core.auth.login'));

        $this->actingAs(User::factory()->create())->get(route('core.auth.login'))->assertRedirect(route('core.home'));
    }

    public function test_user_can_log_in_with_username(): void
    {
        $user = User::factory()->create(['username' => 'jane.doe']);

        $this->login('  Jane.Doe ')->assertRedirect(route('core.home'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->refresh()->last_login_at);
    }

    public function test_user_can_log_in_with_email(): void
    {
        $user = User::factory()->create(['email' => 'jane@example.test']);

        $this->login('JANE@example.test')->assertRedirect(route('core.home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_user_without_an_email_can_log_in_with_username(): void
    {
        $user = User::factory()->withoutEmail()->create(['username' => 'floor1']);

        $this->login('floor1')->assertRedirect(route('core.home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_credentials_are_rejected_with_a_generic_message(): void
    {
        User::factory()->create(['username' => 'jane']);

        $this->from(route('core.auth.login'))->login('jane', 'wrong-password')->assertSessionHasErrors(['identifier' => 'These credentials do not match our records.']);
        $this->login('nobody', 'whatever')->assertSessionHasErrors(['identifier' => 'These credentials do not match our records.']);

        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create(['username' => 'jane']);
        RateLimiter::clear('x');

        for ($i = 0; $i < config('tex.auth.max_login_attempts'); $i++) {
            $this->login('jane', 'wrong-password')->assertSessionHasErrors('identifier');
        }

        // Even the correct password is refused while locked out.
        $response = $this->login('jane');
        $response->assertSessionHasErrors('identifier');
        $this->assertStringContainsString('Too many sign-in attempts', session('errors')->first('identifier'));
        $this->assertGuest();
    }

    public function test_inactive_and_suspended_accounts_cannot_log_in(): void
    {
        User::factory()->inactive()->create(['username' => 'idle']);
        User::factory()->suspended()->create(['username' => 'banned']);

        $this->login('idle')->assertSessionHasErrors('identifier');
        $this->assertGuest();
        $this->login('banned')->assertSessionHasErrors('identifier');
        $this->assertGuest();
    }

    public function test_session_is_regenerated_on_login(): void
    {
        User::factory()->create(['username' => 'jane']);
        $this->get(route('core.auth.login'));
        $before = session()->getId();

        $this->login('jane');

        $this->assertNotSame($before, session()->getId());
    }

    public function test_deactivating_a_user_ends_their_signed_in_session(): void
    {
        $admin = $this->userWithPermissions('core.users.view', 'core.users.deactivate');
        $victim = User::factory()->create();

        $victim->forceFill(['username' => 'victim'])->save();
        $this->login('victim');
        $this->get(route('core.home'))->assertOk();

        app(ChangeUserStatus::class)->execute($admin, $victim, UserStatus::Inactive);
        $this->app['auth']->forgetGuards();

        $this->get(route('core.home'))->assertRedirect(route('core.auth.login'));
        $this->assertGuest();
    }

    public function test_deactivation_rotates_the_remember_token(): void
    {
        $admin = $this->userWithPermissions('core.users.deactivate');
        $victim = User::factory()->create(['remember_token' => 'old-token']);

        app(ChangeUserStatus::class)->execute($admin, $victim, UserStatus::Inactive);

        $this->assertNotSame('old-token', $victim->refresh()->remember_token);
    }

    public function test_logout_ends_the_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('core.auth.logout'))->assertRedirect(route('core.auth.login'));

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.logout', 'user_id' => $user->id]);
    }

    public function test_logout_requires_post(): void
    {
        $this->actingAs(User::factory()->create())->get('/logout')->assertStatus(405);
    }

    public function test_login_form_carries_a_csrf_token(): void
    {
        $this->get(route('core.auth.login'))->assertSee('name="_token"', false);
    }

    public function test_user_can_change_their_password(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(ChangePassword::class)
            ->set('current_password', UserFactory::PASSWORD)
            ->set('password', 'Brand-New-Pass-9')
            ->set('password_confirmation', 'Brand-New-Pass-9')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('Brand-New-Pass-9', $user->refresh()->password));
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.password_changed', 'user_id' => $user->id]);
    }

    public function test_password_change_requires_the_current_password_and_a_strong_new_one(): void
    {
        $this->actingAs($user = User::factory()->create());

        Livewire::test(ChangePassword::class)
            ->set('current_password', 'not-my-password')->set('password', 'Brand-New-Pass-9')->set('password_confirmation', 'Brand-New-Pass-9')
            ->call('save')->assertHasErrors('current_password');

        Livewire::test(ChangePassword::class)
            ->set('current_password', UserFactory::PASSWORD)->set('password', 'weak')->set('password_confirmation', 'weak')
            ->call('save')->assertHasErrors('password');

        Livewire::test(ChangePassword::class)
            ->set('current_password', UserFactory::PASSWORD)->set('password', UserFactory::PASSWORD)->set('password_confirmation', UserFactory::PASSWORD)
            ->call('save')->assertHasErrors('password');

        $this->assertTrue(Hash::check(UserFactory::PASSWORD, $user->refresh()->password));
    }

    public function test_first_login_forces_a_password_change(): void
    {
        $user = User::factory()->mustChangePassword()->create(['username' => 'newbie']);

        $this->login('newbie');
        $this->get(route('core.home'))->assertRedirect(route('core.account.password'));
        $this->get(route('core.account.password'))->assertOk()->assertSee('You must choose a new password');
        $this->actingAs($user);

        Livewire::test(ChangePassword::class)
            ->set('current_password', UserFactory::PASSWORD)->set('password', 'Fresh-Secret-77')->set('password_confirmation', 'Fresh-Secret-77')
            ->call('save')->assertRedirect(route('core.home'));

        $this->assertFalse($user->refresh()->must_change_password);
        $this->flushSession();
        $this->actingAs($user->refresh())->withSession($this->freshSession())->get(route('core.home'))->assertOk();
    }

    public function test_changing_a_password_invalidates_other_signed_in_sessions(): void
    {
        $user = User::factory()->create(['username' => 'jane']);
        $this->login('jane');
        $this->get(route('core.home'))->assertOk();

        // e.g. an administrator reset elsewhere.
        $user->forceFill(['password' => 'Changed-Elsewhere-1'])->save();
        $this->app['auth']->forgetGuards();

        $this->get(route('core.home'))->assertRedirect(route('core.auth.login'));
    }

    public function test_a_user_who_must_change_their_password_is_denied_permissioned_actions(): void
    {
        $user = $this->userWithPermissions('core.users.view');
        $user->forceFill(['must_change_password' => true])->save();

        $this->actingAs($user)->get('/admin/users')->assertRedirect(route('core.account.password'));
        $this->assertFalse($user->can('core.users.view'));
    }

    public function test_forgot_password_explains_admin_assisted_reset_when_email_recovery_is_off(): void
    {
        config(['tex.auth.email_recovery' => false]);
        Notification::fake();

        $this->get(route('core.auth.forgot-password'))->assertOk()->assertSee('Ask a system administrator');
        $this->post(route('core.auth.forgot-password.store'), ['email' => 'a@example.test'])->assertNotFound();
        Notification::assertNothingSent();
    }

    public function test_reset_link_is_sent_only_to_active_accounts_with_a_neutral_response(): void
    {
        config(['tex.auth.email_recovery' => true]);
        Notification::fake();
        $active = User::factory()->create(['email' => 'on@example.test']);
        $inactive = User::factory()->inactive()->create(['email' => 'off@example.test']);

        $this->post(route('core.auth.forgot-password.store'), ['email' => 'on@example.test'])->assertSessionHas('success');
        $this->post(route('core.auth.forgot-password.store'), ['email' => 'off@example.test'])->assertSessionHas('success');
        $this->post(route('core.auth.forgot-password.store'), ['email' => 'ghost@example.test'])->assertSessionHas('success');

        Notification::assertSentTo($active, ResetPassword::class);
        Notification::assertNotSentTo($inactive, ResetPassword::class);
    }

    public function test_password_can_be_reset_with_a_valid_token(): void
    {
        $user = User::factory()->create(['email' => 'on@example.test', 'must_change_password' => true]);
        $token = Password::createToken($user);

        $this->post(route('core.auth.reset-password.store'), [
            'token' => $token, 'email' => 'on@example.test', 'password' => 'Reset-Secret-55', 'password_confirmation' => 'Reset-Secret-55',
        ])->assertRedirect(route('core.auth.login'));

        $user->refresh();
        $this->assertTrue(Hash::check('Reset-Secret-55', $user->password));
        $this->assertFalse($user->must_change_password);

        // The token is single use.
        $this->post(route('core.auth.reset-password.store'), [
            'token' => $token, 'email' => 'on@example.test', 'password' => 'Another-Secret-66', 'password_confirmation' => 'Another-Secret-66',
        ])->assertSessionHasErrors('email');
    }

    public function test_authenticated_user_cannot_access_guest_only_pages(): void
    {
        Auth::login(User::factory()->create());

        $this->get(route('core.auth.forgot-password'))->assertRedirect(route('core.home'));
    }
}
