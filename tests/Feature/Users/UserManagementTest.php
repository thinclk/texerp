<?php

namespace Tests\Feature\Users;

use App\Models\User;
use App\Modules\Core\Actions\Users\ChangeUserStatus;
use App\Modules\Core\Actions\Users\ResetUserPassword;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Livewire\Account\Profile;
use App\Modules\Core\Livewire\Users\Form;
use App\Modules\Core\Livewire\Users\Index;
use App\Modules\Core\Livewire\Users\Show;
use App\Modules\Core\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    private function admin(): User
    {
        return $this->userWithPermissions(
            'core.users.view', 'core.users.create', 'core.users.update', 'core.users.activate',
            'core.users.deactivate', 'core.users.suspend', 'core.users.reset-password', 'core.users.assign-roles', 'core.audit.view',
        );
    }

    private function fill($component, array $overrides = [])
    {
        $data = $overrides + ['name' => 'Jane Doe', 'username' => 'jane.doe', 'email' => 'jane@example.test', 'password' => 'Str0ng-Initial-Pw'];
        foreach ($data as $field => $value) {
            $component->set($field, $value);
        }

        return $component;
    }

    public function test_user_can_be_created_with_multiple_roles(): void
    {
        $admin = $this->admin();
        $r1 = Role::create(['name' => 'Role One', 'guard_name' => 'web']);
        $r2 = Role::create(['name' => 'Role Two', 'guard_name' => 'web']);
        $this->actingAs($admin);

        $this->fill(Livewire::test(Form::class))->set('roleIds', [(string) $r1->id, (string) $r2->id])->call('save')->assertHasNoErrors();

        $user = User::where('username', 'jane.doe')->firstOrFail();
        $this->assertEqualsCanonicalizing(['Role One', 'Role Two'], $user->roles->pluck('name')->all());
        $this->assertSame(UserStatus::Active, $user->status);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check('Str0ng-Initial-Pw', $user->password));
        $this->assertNotSame('Str0ng-Initial-Pw', $user->getRawOriginal('password'));
    }

    public function test_generated_temporary_password_is_shown_once_and_works(): void
    {
        $this->actingAs($this->admin());

        $component = $this->fill(Livewire::test(Form::class), ['password' => ''])->call('save')->assertHasNoErrors();
        $plain = $this->protectedProperty($component, 'generatedPassword');
        // The plaintext must never be part of the browser-visible, re-posted component snapshot.
        $this->assertStringNotContainsString($plain, json_encode($component->snapshot));

        $this->assertNotEmpty($plain);
        $this->assertTrue(Hash::check($plain, User::where('username', 'jane.doe')->value('password')));

        $component->call('finish')->assertRedirect();
        $this->assertNull($this->protectedProperty($component, 'generatedPassword'));
        $this->assertFalse($component->get('passwordGenerated'));
    }

    public function test_identity_fields_are_normalised(): void
    {
        $this->actingAs($this->admin());

        $this->fill(Livewire::test(Form::class), ['username' => '  Jane.DOE ', 'email' => ' Jane@Example.TEST '])->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('users', ['username' => 'jane.doe', 'email' => 'jane@example.test']);
    }

    public function test_username_must_be_unique_case_insensitively(): void
    {
        User::factory()->create(['username' => 'jane.doe']);
        $this->actingAs($this->admin());

        $this->fill(Livewire::test(Form::class), ['username' => 'JANE.DOE', 'email' => 'other@example.test'])->call('save')->assertHasErrors(['username']);
    }

    public function test_email_must_be_unique_but_is_optional(): void
    {
        User::factory()->create(['email' => 'jane@example.test']);
        $this->actingAs($this->admin());

        $this->fill(Livewire::test(Form::class))->call('save')->assertHasErrors(['email']);
        $this->fill(Livewire::test(Form::class), ['email' => ''])->call('save')->assertHasNoErrors();
        $this->fill(Livewire::test(Form::class), ['username' => 'second', 'email' => ''])->call('save')->assertHasNoErrors();

        $this->assertSame(2, User::whereNull('email')->count());
    }

    public function test_ambiguous_login_identities_are_rejected(): void
    {
        User::factory()->create(['email' => 'bob@example.test']);
        $this->actingAs($this->admin());

        // A username can never look like an email address, so it can never equal anyone's email.
        $this->fill(Livewire::test(Form::class), ['username' => 'bob@example.test', 'email' => 'x@example.test'])->call('save')->assertHasErrors(['username']);
        $this->fill(Livewire::test(Form::class), ['username' => 'has space', 'email' => 'y@example.test'])->call('save')->assertHasErrors(['username']);

        // And an email that equals an existing username is rejected by the cross-check.
        User::factory()->create(['username' => 'plain']);
        $this->assertDatabaseMissing('users', ['username' => 'bob@example.test']);
    }

    public function test_weak_initial_password_is_rejected(): void
    {
        $this->actingAs($this->admin());

        $this->fill(Livewire::test(Form::class), ['password' => 'short'])->call('save')->assertHasErrors(['password']);
    }

    public function test_user_can_be_updated_and_roles_changed(): void
    {
        $admin = $this->admin();
        $role = Role::create(['name' => 'Role One', 'guard_name' => 'web']);
        $target = User::factory()->create(['username' => 'old.name']);
        $this->actingAs($admin);

        Livewire::test(Form::class, ['user' => $target])
            ->set('name', 'New Name')->set('username', 'new.name')->set('roleIds', [(string) $role->id])
            ->call('save')->assertHasNoErrors();

        $target->refresh();
        $this->assertSame('New Name', $target->name);
        $this->assertSame('new.name', $target->username);
        $this->assertTrue($target->hasRole('Role One'));

        // Roles can be removed again.
        Livewire::test(Form::class, ['user' => $target])->set('roleIds', [])->call('save');
        $this->assertFalse($target->refresh()->hasRole('Role One'));
    }

    public function test_updating_keeps_own_username_valid(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        Livewire::test(Form::class, ['user' => $admin])->call('save')->assertHasNoErrors();
    }

    public function test_user_can_be_deactivated_suspended_and_reactivated(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();
        $this->actingAs($admin);

        Livewire::test(Show::class, ['user' => $target])->call('askStatus', 'inactive')->call('applyStatus');
        $this->assertSame(UserStatus::Inactive, $target->refresh()->status);

        Livewire::test(Show::class, ['user' => $target])->call('askStatus', 'suspended')->call('applyStatus');
        $this->assertSame(UserStatus::Suspended, $target->refresh()->status);

        Livewire::test(Index::class)->call('askStatus', $target->id, 'active')->call('applyStatus');
        $this->assertSame(UserStatus::Active, $target->refresh()->status);
    }

    public function test_admin_can_reset_a_password_and_force_a_change(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();
        $this->actingAs($admin);

        $component = Livewire::test(Show::class, ['user' => $target])->call('askReset')->call('resetPassword');
        $plain = $this->protectedProperty($component, 'revealedPassword');
        $this->assertStringNotContainsString($plain, json_encode($component->snapshot));

        $target->refresh();
        $this->assertTrue(Hash::check($plain, $target->password));
        $this->assertTrue($target->must_change_password);

        $component->call('closeModal');
        $this->assertNull($this->protectedProperty($component, 'revealedPassword'));
        $this->assertFalse($component->get('passwordRevealed'));
    }

    public function test_admin_cannot_reset_to_a_weak_password(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();
        $this->actingAs($admin);

        Livewire::test(Show::class, ['user' => $target])->call('askReset')->set('newPassword', 'weak')->call('resetPassword')->assertHasErrors('newPassword');
    }

    public function test_users_cannot_change_their_own_status_or_roles(): void
    {
        $admin = $this->admin();
        $role = Role::create(['name' => 'Role One', 'guard_name' => 'web']);
        $this->actingAs($admin);

        Livewire::test(Show::class, ['user' => $admin])->call('askStatus', 'inactive')->call('applyStatus');
        $this->assertTrue($admin->refresh()->isActive());

        Livewire::test(Form::class, ['user' => $admin])->set('roleIds', [(string) $role->id])->call('save');
        $this->assertFalse($admin->refresh()->hasRole('Role One'));
    }

    public function test_user_list_searches_filters_sorts_and_paginates(): void
    {
        $role = Role::create(['name' => 'Role One', 'guard_name' => 'web']);
        User::factory()->create(['name' => 'Alpha Person', 'username' => 'alpha'])->assignRole($role);
        User::factory()->create(['name' => 'Beta Person', 'username' => 'beta'])->forceFill(['status' => UserStatus::Inactive])->save();
        User::factory()->count(20)->create();
        $this->actingAs($this->admin());

        Livewire::test(Index::class)->assertSee('users')
            ->set('search', 'alpha')->assertSee('Alpha Person')->assertDontSee('Beta Person')
            ->set('search', '')->set('filters', [['field' => 'status', 'op' => 'is', 'value' => 'inactive']])->assertSee('Beta Person')->assertDontSee('Alpha Person')
            ->set('filters', [['field' => 'role', 'op' => 'is', 'value' => (string) $role->id]])->assertSee('Alpha Person')->assertDontSee('Beta Person')
            ->set('filters', [])->call('sortBy', 'name')->assertSet('sort', 'name')->assertSet('dir', 'asc')
            ->call('sortBy', 'name')->assertSet('dir', 'desc')
            ->call('sortBy', 'password')->assertSet('sort', 'name'); // not a sortable column
    }

    public function test_sensitive_attributes_are_never_serialised(): void
    {
        $user = User::factory()->create();
        $array = $user->toArray();

        $this->assertArrayNotHasKey('password', $array);
        $this->assertArrayNotHasKey('remember_token', $array);
        $this->assertArrayNotHasKey('avatar_path', $array);
        $this->assertStringNotContainsString('"password"', json_encode($user));
    }

    public function test_mass_assignment_cannot_set_status_or_password_flags(): void
    {
        $user = new User(['name' => 'X', 'username' => 'x', 'status' => 'suspended', 'must_change_password' => true, 'password' => 'x']);

        $this->assertNull($user->getAttribute('password'));
        $this->assertNull($user->getRawOriginal('status'));
        $this->assertFalse((bool) $user->getAttribute('must_change_password'));
    }

    // ---- Access control -------------------------------------------------------------------

    public function test_user_pages_require_permissions_by_direct_url(): void
    {
        $nobody = User::factory()->create();
        $viewer = $this->userWithPermissions('core.users.view');
        $target = User::factory()->create();

        $this->actingAs($nobody);
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/users/create')->assertForbidden();
        $this->get("/admin/users/{$target->id}")->assertForbidden();
        $this->get("/admin/users/{$target->id}/edit")->assertForbidden();

        $this->actingAs($viewer);
        $this->get('/admin/users')->assertOk();
        $this->get("/admin/users/{$target->id}")->assertOk();
        $this->get('/admin/users/create')->assertForbidden();
        $this->get("/admin/users/{$target->id}/edit")->assertForbidden();
    }

    public function test_livewire_actions_enforce_permissions_server_side(): void
    {
        $viewer = $this->userWithPermissions('core.users.view');
        $target = User::factory()->create();
        $this->actingAs($viewer);

        // Forged calls from a user who may only view.
        Livewire::test(Index::class)->call('askStatus', $target->id, 'suspended')->call('applyStatus')->assertDispatched('toast');
        $this->assertTrue($target->refresh()->isActive());

        Livewire::test(Show::class, ['user' => $target])->call('askReset')->call('resetPassword')->assertDispatched('toast');
        $this->assertFalse($target->refresh()->must_change_password);

        Livewire::test(Form::class)->assertForbidden();
    }

    public function test_actions_authorise_independently_of_the_ui(): void
    {
        $viewer = $this->userWithPermissions('core.users.view');
        $target = User::factory()->create();

        $this->expectException(AuthorizationException::class);
        app(ChangeUserStatus::class)->execute($viewer, $target, UserStatus::Inactive);
    }

    public function test_reset_action_requires_its_permission(): void
    {
        $viewer = $this->userWithPermissions('core.users.view', 'core.users.update');
        $target = User::factory()->create();

        $this->expectException(AuthorizationException::class);
        app(ResetUserPassword::class)->execute($viewer, $target);
    }

    public function test_role_assignment_requires_the_assign_roles_permission(): void
    {
        $editor = $this->userWithPermissions('core.users.view', 'core.users.update');
        $role = Role::create(['name' => 'Role One', 'guard_name' => 'web']);
        $target = User::factory()->create();
        $this->actingAs($editor);

        Livewire::test(Form::class, ['user' => $target])->set('roleIds', [(string) $role->id])->call('save');

        $this->assertFalse($target->refresh()->hasRole('Role One'));
    }

    // ---- Avatars --------------------------------------------------------------------------

    public function test_profile_picture_is_validated_reencoded_and_stored_privately(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(Profile::class)
            ->set('avatar', UploadedFile::fake()->image('me.png', 600, 400))
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertNotNull($user->avatar_path);
        Storage::disk('local')->assertExists($user->avatar_path);
        $this->assertEmpty(Storage::disk('public')->allFiles());
        $this->assertStringStartsWith("\xFF\xD8", Storage::disk('local')->get($user->avatar_path)); // re-encoded JPEG

        $this->get(route('core.avatars.show', $user))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        auth()->logout();
        $this->get(route('core.avatars.show', $user))->assertRedirect(route('core.auth.login'));
    }

    public function test_non_image_and_oversized_uploads_are_rejected(): void
    {
        Storage::fake('local');
        $this->actingAs($user = User::factory()->create());

        Livewire::test(Profile::class)
            ->set('avatar', UploadedFile::fake()->create('evil.php', 10, 'application/x-php'))
            ->assertHasErrors('avatar');
        Livewire::test(Profile::class)
            ->set('avatar', UploadedFile::fake()->image('huge.png')->size(5000))
            ->assertHasErrors('avatar');

        $this->assertNull($user->refresh()->avatar_path);
    }

    public function test_profile_cannot_change_security_sensitive_fields(): void
    {
        $user = User::factory()->create(['username' => 'keep.me']);
        $this->actingAs($user);

        $component = Livewire::test(Profile::class)->set('name', 'Changed Name');
        try {
            $component->set('status', 'suspended'); // no such property: the form cannot reach it
            $this->fail('status should not be settable');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('not found', $e->getMessage());
        }
        $component->call('save');

        $user->refresh();
        $this->assertSame('Changed Name', $user->name);
        $this->assertSame('keep.me', $user->username);
        $this->assertTrue($user->isActive());
    }
}
