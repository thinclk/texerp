<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Modules\Core\Actions\Account\UpdateProfile;
use App\Modules\Core\Actions\Roles\CreateRole;
use App\Modules\Core\Actions\Roles\SyncRolePermissions;
use App\Modules\Core\Actions\Roles\UpdateRole;
use App\Modules\Core\Actions\Users\ChangeUserStatus;
use App\Modules\Core\Actions\Users\CreateUser;
use App\Modules\Core\Actions\Users\LastSuperAdminGuard;
use App\Modules\Core\Actions\Users\RequirePasswordChange;
use App\Modules\Core\Actions\Users\ResetUserPassword;
use App\Modules\Core\Actions\Users\RevokeUserAccess;
use App\Modules\Core\Actions\Users\SyncUserRoles;
use App\Modules\Core\Actions\Users\UpdateUser;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Http\Middleware\EnsurePasswordIsChanged;
use App\Modules\Core\Http\Middleware\EnsureSessionIsCurrent;
use App\Modules\Core\Http\Middleware\EnsureUserIsActive;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\PasswordRules;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Livewire\Mechanisms\PersistentMiddleware\PersistentMiddleware;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Regression tests for the security-hardening pass that followed the Phase 01.02–01.04 review. */
class SecurityHardeningTest extends TestCase
{
    private function login(string $identifier, ?string $password = null)
    {
        return $this->post(route('core.auth.login.store'), ['identifier' => $identifier, 'password' => $password ?? UserFactory::PASSWORD]);
    }

    private function fromIp(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    // ---- failed-login audit never stores what was typed ------------------------------------

    public function test_failed_login_audit_never_stores_the_raw_identifier_even_when_it_looks_like_a_username_or_email(): void
    {
        // A password typed into the identifier box can look exactly like a username or an email address.
        foreach (['correcthorse99', 'Hunter2.Password@example.com', 'x'] as $typed) {
            $this->login($typed, 'whatever-123');
        }

        $dump = AuditLog::query()->where('event', 'auth.login_failed')->get()->toJson();
        $this->assertStringNotContainsString('correcthorse99', $dump);
        $this->assertStringNotContainsStringIgnoringCase('hunter2', $dump);
        $this->assertStringNotContainsString('whatever-123', $dump);

        $log = AuditLog::query()->where('event', 'auth.login_failed')->latest('id')->first();
        $this->assertArrayNotHasKey('identifier', $log->new_values);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $log->new_values['identifier_fingerprint']);
    }

    public function test_the_same_input_has_the_same_fingerprint_and_different_input_does_not(): void
    {
        $this->login('alpha1', 'x');
        $this->login('Alpha1 ', 'x');
        $this->login('beta22', 'x');

        $prints = AuditLog::query()->where('event', 'auth.login_failed')->orderBy('id')->get()->pluck('new_values.identifier_fingerprint');
        $this->assertSame($prints[0], $prints[1]);
        $this->assertNotSame($prints[0], $prints[2]);
    }

    public function test_lockout_audit_also_stores_only_a_fingerprint(): void
    {
        config(['tex.auth.max_login_attempts' => 2]);
        foreach (range(1, 3) as $i) {
            $this->login('secretlooking99', 'nope');
        }

        $this->assertStringNotContainsString('secretlooking99', AuditLog::all()->toJson());
        $this->assertTrue(AuditLog::query()->where('event', 'auth.login_locked')->exists());
    }

    // ---- additional rate limits -------------------------------------------------------------

    public function test_one_account_is_throttled_across_different_ip_addresses(): void
    {
        config(['tex.auth.max_login_attempts' => 100, 'tex.auth.max_attempts_per_account' => 3, 'tex.auth.max_attempts_per_ip' => 100]);
        User::factory()->create(['username' => 'jane']);

        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
            $this->fromIp($ip)->login('jane', 'wrong-password-1');
        }

        // A fourth IP address, with the CORRECT password, is still refused: the account itself is locked.
        $this->fromIp('10.0.0.4')->login('jane')->assertSessionHasErrors('identifier')->assertStatus(302);
        $this->assertGuest();
    }

    public function test_one_ip_address_is_throttled_across_different_accounts(): void
    {
        config(['tex.auth.max_login_attempts' => 100, 'tex.auth.max_attempts_per_account' => 100, 'tex.auth.max_attempts_per_ip' => 3]);
        User::factory()->create(['username' => 'victim']);

        foreach (['u1', 'u2', 'u3'] as $name) {
            $this->fromIp('10.9.9.9')->login($name, 'wrong-password-1');
        }

        $this->fromIp('10.9.9.9')->login('victim')->assertSessionHasErrors('identifier');
        $this->assertGuest();
        // ...while a different address is unaffected.
        $this->fromIp('10.9.9.10')->login('victim')->assertRedirect(route('core.home'));
    }

    public function test_unknown_and_real_accounts_are_throttled_identically(): void
    {
        config(['tex.auth.max_attempts_per_account' => 2]);
        User::factory()->create(['username' => 'real']);

        foreach (['real', 'ghost'] as $name) {
            $this->login($name, 'bad-password-1');
            $this->login($name, 'bad-password-1');
            $this->login($name, 'bad-password-1')->assertSessionHasErrors('identifier');
            $this->assertStringContainsString('Too many', session('errors')->first('identifier'));
        }
    }

    // ---- forced password change cannot be bypassed with a header ----------------------------

    public function test_the_x_livewire_header_does_not_bypass_the_forced_password_change(): void
    {
        $user = $this->userWithPermissions('core.users.view');
        $user->forceFill(['must_change_password' => true])->save();
        $this->actingAs($user)->withSession($this->freshSession());

        $this->withHeaders(['X-Livewire' => 'true'])->get(route('core.users.index'))->assertRedirect(route('core.account.password'));
        $this->withHeaders(['X-Livewire' => '1'])->get(route('core.home'))->assertRedirect(route('core.account.password'));

        // Only the password page and logout stay reachable.
        $this->get(route('core.account.password'))->assertOk();
        $this->post(route('core.auth.logout'))->assertRedirect();
    }

    public function test_flagged_accounts_cannot_reach_any_other_page(): void
    {
        $user = $this->superAdmin();
        $user->forceFill(['must_change_password' => true])->save();
        $this->actingAs($user)->withSession($this->freshSession());

        foreach (['core.home', 'core.users.index', 'core.roles.index', 'core.audit.index', 'core.account.profile', 'core.account.appearance'] as $route) {
            $this->get(route($route))->assertRedirect(route('core.account.password'));
        }
    }

    public function test_livewire_persistent_middleware_covers_account_state_session_and_authorisation(): void
    {
        $persistent = Livewire::getPersistentMiddleware();

        foreach ([EnsureUserIsActive::class, EnsureSessionIsCurrent::class, EnsurePasswordIsChanged::class, AuthenticateSession::class, Authorize::class] as $class) {
            $this->assertContains($class, $persistent, "{$class} must re-run on Livewire update requests");
        }
    }

    /** Fetch a real page as $user and return the first Livewire snapshot on it, ready to post back. */
    private function snapshotOf(User $user, string $routeName, bool $actAs = true): string
    {
        $html = ($actAs ? $this->actingAs($user)->withSession($this->freshSession()) : $this)->get(route($routeName))->assertOk()->getContent();
        preg_match('/wire:snapshot="([^"]+)"/', $html, $m);
        $this->assertNotEmpty($m, 'page has no Livewire component');

        return html_entity_decode($m[1], ENT_QUOTES);
    }

    private function livewireUpdate(string $snapshot, array $updates = [], array $calls = [])
    {
        // Livewire memoises "middleware already applied for this route" on a singleton for the life of the
        // process. Real requests each get a fresh process/app, so reset it to behave like one.
        $persistent = app(PersistentMiddleware::class);
        (new \ReflectionProperty($persistent, 'lastMiddlewareRoute'))->setValue($persistent, null);

        return $this->withHeaders(['X-Livewire' => 'true', 'Accept' => 'application/json'])->postJson(Livewire::getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => $updates ?: new \stdClass, 'calls' => $calls]],
        ]);
    }

    public function test_livewire_updates_are_refused_once_the_account_is_flagged_suspended_or_revoked(): void
    {
        $user = $this->userWithPermissions('core.users.view');
        $snapshot = $this->snapshotOf($user, 'core.users.index');

        $this->livewireUpdate($snapshot)->assertOk(); // baseline: allowed

        $user->forceFill(['must_change_password' => true])->save();
        $this->app['auth']->forgetGuards(); // a real request builds a fresh user object; the test kernel reuses one
        $this->assertNotSame(200, $this->livewireUpdate($snapshot)->status(), 'flagged account must not update a component on another page');

        $user->forceFill(['must_change_password' => false, 'status' => UserStatus::Suspended])->save();
        $this->app['auth']->forgetGuards();
        $this->assertNotSame(200, $this->livewireUpdate($snapshot)->status(), 'suspended account must be refused');
    }

    public function test_livewire_updates_are_refused_after_the_permission_is_removed(): void
    {
        $user = $this->userWithPermissions('core.users.view');
        $snapshot = $this->snapshotOf($user, 'core.users.index');

        $user->roles()->first()->revokePermissionTo('core.users.view');
        $this->app['auth']->forgetGuards();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertNotSame(200, $this->livewireUpdate($snapshot)->status());
    }

    // ---- temporary passwords stay out of component state, logs and the session --------------

    public function test_temporary_passwords_never_enter_the_session_or_the_audit_log(): void
    {
        $admin = $this->userWithPermissions('core.users.create', 'core.users.reset-password');
        $user = app(CreateUser::class)->execute($admin, ['name' => 'T', 'username' => 'temp.user', 'password' => 'Initial-Secret-1'], []);
        $temp = app(ResetUserPassword::class)->execute($admin, $user);

        $this->assertStringNotContainsString($temp, AuditLog::all()->toJson());
        $this->assertStringNotContainsString($temp, json_encode(session()->all()));
        $this->assertStringNotContainsString('Initial-Secret-1', AuditLog::all()->toJson());
    }

    public function test_password_fields_are_never_flashed_back_to_the_session(): void
    {
        $this->fromIp('10.1.1.1')->post(route('core.auth.login.store'), ['identifier' => '', 'password' => 'Typed-Secret-9']);

        $this->assertStringNotContainsString('Typed-Secret-9', json_encode(session()->all()));
    }

    // ---- access revocation survives reactivation --------------------------------------------

    public function test_a_session_issued_before_suspension_stays_dead_after_reactivation(): void
    {
        $admin = $this->userWithPermissions('core.users.suspend', 'core.users.activate');
        $user = User::factory()->create(['username' => 'jane']);

        $this->login('jane')->assertRedirect(route('core.home'));
        $this->get(route('core.home'))->assertOk();

        $this->travel(5)->seconds();
        app(ChangeUserStatus::class)->execute($admin, $user, UserStatus::Suspended);
        $this->app['auth']->forgetGuards();
        $this->get(route('core.home'))->assertRedirect(route('core.auth.login'));

        // The suspended session was already cleared by the request above, so re-create the situation
        // that matters: a still-valid session cookie (a copy) presented AFTER the account is active again.
        $this->travel(5)->seconds();
        app(ChangeUserStatus::class)->execute($admin, $user->refresh(), UserStatus::Active);
        $stale = [EnsureSessionIsCurrent::KEY => now()->subSeconds(60)->getTimestamp()];
        $this->app['auth']->forgetGuards();
        $this->actingAs($user->refresh())->withSession($stale)->get(route('core.home'))->assertRedirect(route('core.auth.login'));
        $this->assertGuest();

        // A genuinely new sign-in works.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->login('jane')->assertRedirect(route('core.home'));
        $this->get(route('core.home'))->assertOk();
    }

    public function test_password_reset_and_forced_change_revoke_existing_sessions(): void
    {
        $admin = $this->userWithPermissions('core.users.reset-password');
        $user = User::factory()->create();
        $stale = [EnsureSessionIsCurrent::KEY => now()->subMinutes(5)->getTimestamp()];

        app(RequirePasswordChange::class)->execute($admin, $user);
        $this->assertNotNull($user->refresh()->sessions_revoked_at);
        $this->actingAs($user)->withSession($stale)->get(route('core.home'))->assertRedirect(route('core.auth.login'));

        $user->forceFill(['sessions_revoked_at' => null])->save();
        $this->app['auth']->forgetGuards();
        app(ResetUserPassword::class)->execute($admin, $user->refresh());
        $this->assertNotNull($user->refresh()->sessions_revoked_at);
        $this->actingAs($user)->withSession($stale)->get(route('core.home'))->assertRedirect(route('core.auth.login'));
    }

    public function test_changing_your_own_password_over_livewire_keeps_you_signed_in(): void
    {
        // Regression (found in browser verification): logoutOtherDevices() only rehashes the password and a Livewire
        // update request never reaches AuthenticateSession's "store the new hash" step, so the user's own session
        // hash went stale and the very next page load signed them out. Driven over real HTTP, not Livewire::test().
        $this->travelTo(now()->startOfSecond()->addMicroseconds(900000));
        $user = User::factory()->mustChangePassword()->create(['username' => 'jane']);
        $this->login('jane')->assertRedirect();
        $this->get(route('core.account.password'))->assertOk();

        $snapshot = $this->snapshotOf($user, 'core.account.password', false);
        $response = $this->livewireUpdate($snapshot, ['current_password' => UserFactory::PASSWORD, 'password' => 'Fresh-Secret-77', 'password_confirmation' => 'Fresh-Secret-77'], [['method' => 'save', 'params' => [], 'metadata' => new \stdClass]]);
        $response->assertOk();
        $this->assertFalse($user->refresh()->must_change_password);

        $this->flushHeaders();
        $this->app['auth']->forgetGuards(); // the test kernel keeps the pre-change user object; a real request loads it fresh
        $this->get(route('core.home'))->assertOk();
    }

    public function test_database_sessions_of_the_user_are_deleted_on_revocation(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        \DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        \DB::table('sessions')->insert(['id' => 'def', 'user_id' => User::factory()->create()->id, 'payload' => '', 'last_activity' => time()]);

        app(RevokeUserAccess::class)->execute($user);

        $this->assertDatabaseMissing('sessions', ['id' => 'abc']);
        $this->assertDatabaseHas('sessions', ['id' => 'def']);
    }

    public function test_a_session_rebuilt_from_a_remember_me_cookie_is_stamped_not_locked_out(): void
    {
        $user = User::factory()->create(['sessions_revoked_at' => now()->subDay()]);
        $this->actingAs($user);
        $guard = Auth::guard('web');
        (new \ReflectionProperty($guard, 'viaRemember'))->setValue($guard, true); // as if authenticated by the cookie

        $run = function () use ($user) {
            $request = Request::create('/');
            $request->setLaravelSession(app('session.store'));
            $request->setUserResolver(fn () => $user);

            return [(new EnsureSessionIsCurrent)->handle($request, fn () => response('ok')), $request];
        };

        [$response, $request] = $run();
        $this->assertSame(200, $response->getStatusCode());
        $this->assertNotNull($request->session()->get(EnsureSessionIsCurrent::KEY));

        // ...whereas a stamp-less session that did NOT come from a remember cookie is rejected.
        $request->session()->flush();
        (new \ReflectionProperty($guard, 'viaRemember'))->setValue($guard, false);
        [$response] = $run();
        $this->assertSame(302, $response->getStatusCode());
    }

    // ---- email trust ------------------------------------------------------------------------

    public function test_changing_an_email_address_clears_its_verification(): void
    {
        $user = User::factory()->create(['email' => 'old@example.test']);
        $this->assertNotNull($user->email_verified_at);

        $user->update(['email' => 'new@example.test']);
        $this->assertNull($user->refresh()->email_verified_at);

        $user->forceFill(['email_verified_at' => now()])->save();
        $user->update(['name' => 'Renamed']); // unrelated change keeps verification
        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_email_changes_through_actions_clear_verification(): void
    {
        $admin = $this->userWithPermissions('core.users.update');
        $user = User::factory()->create(['username' => 'jane', 'email' => 'old@example.test']);

        app(UpdateUser::class)->execute($admin, $user, ['name' => $user->name, 'username' => 'jane', 'email' => 'changed@example.test']);
        $this->assertNull($user->refresh()->email_verified_at);

        $user->forceFill(['email_verified_at' => now()])->save();
        app(UpdateProfile::class)->execute($user, ['name' => 'Jane', 'email' => 'again@example.test']);
        $this->assertNull($user->refresh()->email_verified_at);
    }

    public function test_unverified_addresses_cannot_be_used_for_password_recovery(): void
    {
        config(['tex.auth.email_recovery' => true]);
        Notification::fake();
        $unverified = User::factory()->unverified()->create(['email' => 'unverified@example.test']);
        $verified = User::factory()->create(['email' => 'verified@example.test']);

        $this->post(route('core.auth.forgot-password.store'), ['email' => 'unverified@example.test'])->assertSessionHas('success');
        $this->post(route('core.auth.forgot-password.store'), ['email' => 'verified@example.test'])->assertSessionHas('success');

        Notification::assertNotSentTo($unverified, ResetPassword::class);
        Notification::assertSentTo($verified, ResetPassword::class);
    }

    public function test_email_recovery_is_disabled_by_default(): void
    {
        $this->assertFalse(config('tex.auth.email_recovery'));
        $this->assertFalse((bool) config('tex.auth.email_recovery'));
    }

    // ---- password handling ------------------------------------------------------------------

    public function test_passwords_longer_than_the_hasher_can_use_are_rejected_not_silently_truncated(): void
    {
        $long = 'Aa1'.str_repeat('x', 70); // 73 bytes
        $this->assertTrue(Validator::make(['p' => $long], ['p' => [PasswordRules::standard()]])->fails());
        $this->assertTrue(Validator::make(['p' => str_repeat('é', 40).'Aa1'], ['p' => [PasswordRules::standard()]])->fails(), '86 bytes');
        $this->assertFalse(Validator::make(['p' => 'Aa1'.str_repeat('x', 69)], ['p' => [PasswordRules::standard()]])->fails(), '72 bytes is allowed');
    }

    public function test_generated_passwords_satisfy_the_policy(): void
    {
        foreach (range(1, 20) as $i) {
            $this->assertFalse(Validator::make(['p' => PasswordRules::generate()], ['p' => [PasswordRules::standard()]])->fails());
        }
    }

    // ---- Actions enforce validation themselves (API-readiness) ------------------------------

    private function creator(): User
    {
        return $this->userWithPermissions('core.users.create', 'core.users.update', 'core.users.assign-roles', 'core.roles.create', 'core.roles.update', 'core.permissions.assign', 'core.roles.view');
    }

    public function test_create_user_validates_by_itself(): void
    {
        $admin = $this->creator();
        $good = ['name' => 'Ok', 'username' => 'ok.user', 'email' => 'ok@example.test', 'password' => 'Valid-Passw0rd'];

        foreach ([
            ['username' => 'a@b.test'], ['username' => 'x'], ['username' => 'Has Space'], ['name' => ''],
            ['email' => 'not-an-email'], ['password' => 'short'], ['password' => 'alllowercase123'], ['password' => str_repeat('Aa1', 30)],
        ] as $bad) {
            try {
                app(CreateUser::class)->execute($admin, [...$good, ...$bad], []);
                $this->fail('expected a validation failure for '.json_encode(array_keys($bad)));
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        $this->assertDatabaseMissing('users', ['username' => 'ok.user']);

        app(CreateUser::class)->execute($admin, $good, []);
        $this->assertDatabaseHas('users', ['username' => 'ok.user']);

        $this->expectException(ValidationException::class); // duplicate username
        app(CreateUser::class)->execute($admin, [...$good, 'email' => 'other@example.test'], []);
    }

    public function test_create_user_authorises_before_it_validates(): void
    {
        $this->expectException(AuthorizationException::class);
        app(CreateUser::class)->execute(User::factory()->create(), ['name' => '', 'username' => '', 'password' => ''], []);
    }

    public function test_update_user_validates_by_itself(): void
    {
        $admin = $this->creator();
        $user = User::factory()->create(['username' => 'jane']);
        User::factory()->create(['username' => 'taken']);

        $this->expectException(ValidationException::class);
        app(UpdateUser::class)->execute($admin, $user, ['name' => 'J', 'username' => 'taken', 'email' => null]);
    }

    public function test_role_actions_validate_by_themselves(): void
    {
        $admin = $this->creator();

        $role = app(CreateRole::class)->execute($admin, '  Buyers  ', 'x');
        $this->assertSame('Buyers', $role->name);

        foreach ([['', null], [str_repeat('n', 101), null], ['Buyers', null], ['Fine', str_repeat('d', 256)]] as [$name, $description]) {
            try {
                app(CreateRole::class)->execute($admin, $name, $description);
                $this->fail('expected a validation failure');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }

        $other = app(CreateRole::class)->execute($admin, 'Sellers');
        $this->expectException(ValidationException::class);
        app(UpdateRole::class)->execute($admin, $other, 'Buyers');
    }

    public function test_sync_actions_validate_their_input_shape(): void
    {
        $admin = $this->creator();
        $target = User::factory()->create();
        $role = Role::create(['name' => 'Plain', 'guard_name' => 'web']);

        foreach ([['abc'], [[1]], [0], [null]] as $bad) {
            try {
                app(SyncUserRoles::class)->execute($admin, $target, $bad);
                $this->fail('expected failure for role ids '.json_encode($bad));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame([], $target->roles()->pluck('id')->all());

        app(SyncUserRoles::class)->execute($admin, $target, [(string) $role->id, $role->id]); // numeric strings and duplicates are fine
        $this->assertSame([$role->id], $target->roles()->pluck('roles.id')->all());

        $this->expectException(ValidationException::class);
        app(SyncRolePermissions::class)->execute($admin, $role, [['core.users.view']]);
    }

    public function test_sync_role_permissions_rejects_unknown_permission_names(): void
    {
        $admin = $this->creator();
        $role = Role::create(['name' => 'Plain', 'guard_name' => 'web']);

        $this->expectException(DomainException::class);
        app(SyncRolePermissions::class)->execute($admin, $role, ['made.up.permission']);
    }

    // ---- Super Administrator protection ------------------------------------------------------

    public function test_the_guard_sees_every_super_administrator_including_the_one_leaving(): void
    {
        $only = $this->superAdmin();
        $this->expectException(DomainException::class);

        \DB::transaction(fn () => app(LastSuperAdminGuard::class)->ensureAnotherActiveRemains($only));
    }

    public function test_an_inactive_super_administrator_does_not_count_as_a_remaining_one(): void
    {
        $leaving = $this->superAdmin();
        $other = $this->superAdmin();
        $other->forceFill(['status' => UserStatus::Suspended])->save();

        $this->expectException(DomainException::class);
        \DB::transaction(fn () => app(LastSuperAdminGuard::class)->ensureAnotherActiveRemains($leaving));
    }

    public function test_the_guard_allows_demotion_when_another_active_super_administrator_exists(): void
    {
        $leaving = $this->superAdmin();
        $this->superAdmin();

        \DB::transaction(fn () => app(LastSuperAdminGuard::class)->ensureAnotherActiveRemains($leaving));
        $this->addToAssertionCount(1);
    }

    public function test_two_super_administrators_cannot_demote_each_other_in_sequence(): void
    {
        $a = $this->superAdmin();
        $b = $this->superAdmin();
        $super = Role::query()->where('name', config('tex.super_admin_role'))->first();
        $actor = $this->userWithPermissions('core.users.assign-roles', 'core.users.suspend');
        $actor->assignRole($super);
        // Actor is the third admin: suspend A (fine), then B (fine), then the actor cannot be removed by itself.
        app(ChangeUserStatus::class)->execute($actor, $a, UserStatus::Suspended);
        app(ChangeUserStatus::class)->execute($actor, $b, UserStatus::Suspended);

        $this->assertTrue($actor->refresh()->isActive());
        $this->assertSame(1, User::query()->whereHas('roles', fn ($q) => $q->where('name', config('tex.super_admin_role')))->where('status', 'active')->count());
    }

    public function test_hashing_uses_a_work_factor_and_never_stores_plaintext(): void
    {
        $user = User::factory()->create(['password' => 'Plain-Secret-12']);

        $this->assertNotSame('Plain-Secret-12', $user->getRawOriginal('password'));
        $this->assertTrue(Hash::check('Plain-Secret-12', $user->password));
        $this->assertFalse(Hash::needsRehash($user->password));
    }
}
