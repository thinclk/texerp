<?php

namespace Tests\Feature\Roles;

use App\Models\User;
use App\Modules\Core\Actions\Roles\CreateRole;
use App\Modules\Core\Actions\Roles\DeleteRole;
use App\Modules\Core\Actions\Roles\SyncRolePermissions;
use App\Modules\Core\Actions\Roles\UpdateRole;
use App\Modules\Core\Actions\Users\ChangeUserStatus;
use App\Modules\Core\Actions\Users\LastSuperAdminGuard;
use App\Modules\Core\Actions\Users\ResetUserPassword;
use App\Modules\Core\Actions\Users\SyncUserRoles;
use App\Modules\Core\Actions\Users\UpdateUser;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Livewire\Roles\Index;
use App\Modules\Core\Livewire\Roles\Show;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\PermissionCatalog;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class); // permissions + standard roles
    }

    private function roleAdmin(): User
    {
        return $this->userWithPermissions('core.roles.view', 'core.roles.create', 'core.roles.update', 'core.roles.delete', 'core.permissions.assign');
    }

    public function test_role_can_be_created_with_no_permissions(): void
    {
        $admin = $this->roleAdmin();
        $this->actingAs($admin);

        Livewire::test(Index::class)->call('openCreate')->set('name', 'Night Shift')->set('description', 'Night staff')->call('create')->assertHasNoErrors();

        $role = Role::where('name', 'Night Shift')->firstOrFail();
        $this->assertCount(0, $role->permissions);
        $this->assertDatabaseHas('audit_logs', ['event' => 'role.created', 'entity_label' => 'Night Shift', 'user_id' => $admin->id]);
    }

    public function test_role_names_must_be_unique(): void
    {
        $this->actingAs($this->roleAdmin());

        Livewire::test(Index::class)->call('openCreate')->set('name', 'Employee')->call('create')->assertHasErrors('name');
    }

    public function test_standard_roles_are_seeded_and_only_administrator_gets_permissions(): void
    {
        $this->assertSame(13, Role::count());
        $this->assertTrue(Role::findByName('Super Administrator', 'web')->isProtected());
        // Administrator defaults: Core + Organisation only. Permissions of later modules (HR ...) are never granted automatically.
        $this->assertSame(count(PermissionCatalog::forModule('core')) + count(PermissionCatalog::forModule('org')), Role::findByName('Administrator', 'web')->permissions()->count());
        $this->assertSame(0, Role::findByName('Administrator', 'web')->permissions()->where('name', 'like', 'hr.%')->count());
        $this->assertSame(0, Role::findByName('HR Manager', 'web')->permissions()->count());
        $this->assertSame(0, Role::findByName('Storekeeper', 'web')->permissions()->count());
        $this->assertSame(0, Role::findByName('Employee', 'web')->permissions()->count());
    }

    public function test_permissions_can_be_assigned_and_revoked(): void
    {
        $admin = $this->superAdmin();
        $role = Role::create(['name' => 'Night Shift', 'guard_name' => 'web']);
        $this->actingAs($admin);

        Livewire::test(Show::class, ['role' => $role])
            ->set('selected', ['core.users.view', 'core.users.update'])->call('savePermissions');
        $this->assertEqualsCanonicalizing(['core.users.view', 'core.users.update'], $role->refresh()->permissions->pluck('name')->all());

        Livewire::test(Show::class, ['role' => $role])->set('selected', ['core.users.view'])->call('savePermissions');
        $this->assertSame(['core.users.view'], $role->refresh()->permissions->pluck('name')->all());
        $this->assertDatabaseHas('audit_logs', ['event' => 'role.permissions_changed', 'entity_label' => 'Night Shift']);
    }

    public function test_select_all_in_a_module_only_selects_what_the_user_may_grant(): void
    {
        $role = Role::create(['name' => 'Night Shift', 'guard_name' => 'web']);
        $this->actingAs($this->roleAdmin());

        $component = Livewire::test(Show::class, ['role' => $role])->call('toggleModule', 'core');

        // roleAdmin holds only 6 core permissions.
        $this->assertEqualsCanonicalizing(
            ['core.roles.view', 'core.roles.create', 'core.roles.update', 'core.roles.delete', 'core.permissions.assign'],
            $component->get('selected'),
        );
        $component->call('toggleModule', 'core')->assertSet('selected', []);
    }

    public function test_unknown_permission_names_are_rejected(): void
    {
        $admin = $this->roleAdmin();
        $role = Role::create(['name' => 'Night Shift', 'guard_name' => 'web']);
        Permission::findOrCreate('core.fake.everything', 'web');

        $this->expectException(DomainException::class);
        app(SyncRolePermissions::class)->execute($admin, $role, ['core.fake.everything']);
    }

    public function test_pages_require_permissions_by_direct_url(): void
    {
        $nobody = User::factory()->create();
        $role = Role::first();

        $this->actingAs($nobody);
        foreach (['/admin/roles', "/admin/roles/{$role->id}", '/admin/activity-log', '/admin/settings'] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->actingAs($this->userWithPermissions('core.settings.view'));
        $this->get('/admin/settings')->assertOk();
        $this->get('/admin/roles')->assertForbidden();
    }

    public function test_role_actions_are_enforced_without_the_ui(): void
    {
        $viewer = $this->userWithPermissions('core.roles.view');
        $role = Role::create(['name' => 'Night Shift', 'guard_name' => 'web']);

        foreach ([
            fn () => app(CreateRole::class)->execute($viewer, 'X'),
            fn () => app(UpdateRole::class)->execute($viewer, $role, 'Y'),
            fn () => app(DeleteRole::class)->execute($viewer, $role),
            fn () => app(SyncRolePermissions::class)->execute($viewer, $role, ['core.users.view']),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected an authorization failure.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_livewire_state_tampering_cannot_grant_permissions_the_user_lacks(): void
    {
        $admin = $this->roleAdmin(); // does NOT hold core.users.* permissions
        $role = Role::create(['name' => 'Night Shift', 'guard_name' => 'web']);
        $this->actingAs($admin);

        Livewire::test(Show::class, ['role' => $role])
            ->set('selected', ['core.users.view', 'core.users.assign-roles'])
            ->call('savePermissions')->assertDispatched('toast');

        $this->assertCount(0, $role->refresh()->permissions);
    }

    // ---- Privilege escalation -------------------------------------------------------------

    public function test_cannot_assign_a_role_with_more_privileges_than_you_hold(): void
    {
        $manager = $this->userWithPermissions('core.users.view', 'core.users.assign-roles');
        $powerful = Role::create(['name' => 'Powerful', 'guard_name' => 'web']);
        $powerful->givePermissionTo('core.roles.delete');
        $target = User::factory()->create();

        $this->expectException(AuthorizationException::class);
        app(SyncUserRoles::class)->execute($manager, $target, [$powerful->id]);
    }

    public function test_can_assign_a_role_within_your_own_privileges(): void
    {
        $manager = $this->userWithPermissions('core.users.view', 'core.users.assign-roles');
        $modest = Role::create(['name' => 'Modest', 'guard_name' => 'web']);
        $modest->givePermissionTo('core.users.view');
        $target = User::factory()->create();

        app(SyncUserRoles::class)->execute($manager, $target, [$modest->id]);

        $this->assertTrue($target->refresh()->hasRole('Modest'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.roles_changed', 'entity_id' => $target->id]);
    }

    public function test_administrator_cannot_assign_the_super_administrator_role(): void
    {
        $administrator = User::factory()->create();
        $administrator->assignRole('Administrator');
        $super = Role::findByName('Super Administrator', 'web');
        $target = User::factory()->create();

        $this->expectException(AuthorizationException::class);
        app(SyncUserRoles::class)->execute($administrator, $target, [$super->id]);
    }

    public function test_cannot_grant_permissions_you_do_not_hold(): void
    {
        $admin = $this->roleAdmin();
        $role = Role::create(['name' => 'Night Shift', 'guard_name' => 'web']);

        $this->expectException(AuthorizationException::class);
        app(SyncRolePermissions::class)->execute($admin, $role, ['core.users.reset-password']);
    }

    public function test_cannot_edit_the_permissions_of_a_role_you_hold(): void
    {
        $admin = $this->roleAdmin();
        $ownRole = $admin->roles->first();

        $this->expectException(AuthorizationException::class);
        app(SyncRolePermissions::class)->execute($admin, $ownRole, ['core.roles.view']);
    }

    public function test_administrator_cannot_manage_super_administrators(): void
    {
        $administrator = User::factory()->create();
        $administrator->assignRole('Administrator');
        $super = $this->superAdmin();

        foreach ([
            fn () => app(UpdateUser::class)->execute($administrator, $super, ['name' => 'Hacked', 'username' => 'hacked']),
            fn () => app(ResetUserPassword::class)->execute($administrator, $super),
            fn () => app(ChangeUserStatus::class)->execute($administrator, $super, UserStatus::Suspended),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected an authorization failure.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertTrue($super->refresh()->isActive());
    }

    public function test_super_administrator_can_manage_other_users_and_roles(): void
    {
        $super = $this->superAdmin();
        $target = User::factory()->create();
        $role = Role::findByName('Administrator', 'web');

        app(SyncUserRoles::class)->execute($super, $target, [$role->id]);
        app(SyncRolePermissions::class)->execute($super, Role::findByName('Employee', 'web'), ['core.users.view']);

        $this->assertTrue($target->refresh()->hasRole('Administrator'));
        $this->assertTrue($super->can('anything.at.all'));
    }

    // ---- Super Administrator protections --------------------------------------------------

    public function test_protected_role_cannot_be_renamed_deleted_or_edited(): void
    {
        $super = $this->superAdmin();
        $role = Role::findByName('Super Administrator', 'web');

        try {
            app(UpdateRole::class)->execute($super, $role, 'Boss');
            $this->fail('rename');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
        try {
            app(DeleteRole::class)->execute($super, $role);
            $this->fail('delete');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
        try {
            app(SyncRolePermissions::class)->execute($super, $role, ['core.users.view']);
            $this->fail('permissions');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('Super Administrator', $role->refresh()->name);
    }

    public function test_guard_blocks_removing_the_last_active_super_administrator(): void
    {
        $guard = app(LastSuperAdminGuard::class);
        $only = $this->superAdmin();

        try {
            $guard->ensureAnotherActiveRemains($only);
            $this->fail('The only super administrator must be protected.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }

        // An inactive second super administrator does not count.
        $second = $this->superAdmin();
        $second->forceFill(['status' => UserStatus::Inactive])->save();
        try {
            $guard->ensureAnotherActiveRemains($only);
            $this->fail('An inactive super administrator must not count.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }

        // With another ACTIVE one, leaving is fine.
        $second->forceFill(['status' => UserStatus::Active])->save();
        $guard->ensureAnotherActiveRemains($only);
        $this->addToAssertionCount(1);
    }

    public function test_actions_refuse_to_leave_no_active_super_administrator(): void
    {
        $a = $this->superAdmin();
        $b = $this->superAdmin();
        $super = Role::findByName('Super Administrator', 'web');

        // a suspends b: fine (a stays active).
        app(ChangeUserStatus::class)->execute($a, $b, UserStatus::Suspended);
        $this->assertSame(UserStatus::Suspended, $b->refresh()->status);

        // Self changes are always refused.
        try {
            app(ChangeUserStatus::class)->execute($a, $a, UserStatus::Inactive);
            $this->fail('self');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
        try {
            app(SyncUserRoles::class)->execute($a, $a, []);
            $this->fail('self roles');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        // Re-activate b, then a demotes b (a remains) ...
        app(ChangeUserStatus::class)->execute($a, $b, UserStatus::Active);
        app(SyncUserRoles::class)->execute($a, $b, []);
        $this->assertFalse($b->refresh()->hasRole($super->name));
        // ... and b, now a plain user, can no longer touch a.
        $this->expectException(AuthorizationException::class);
        app(ChangeUserStatus::class)->execute($b, $a, UserStatus::Inactive);
    }

    public function test_role_in_use_cannot_be_deleted(): void
    {
        $admin = $this->roleAdmin();
        $role = Role::create(['name' => 'Night Shift', 'guard_name' => 'web']);
        User::factory()->create()->assignRole($role);

        $this->expectException(DomainException::class);
        app(DeleteRole::class)->execute($admin, $role);
    }

    public function test_unused_role_can_be_deleted(): void
    {
        $admin = $this->roleAdmin();
        $role = Role::create(['name' => 'Night Shift', 'guard_name' => 'web']);

        app(DeleteRole::class)->execute($admin, $role);

        $this->assertDatabaseMissing('roles', ['name' => 'Night Shift']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'role.deleted', 'entity_label' => 'Night Shift']);
    }

    public function test_role_changes_are_transactional(): void
    {
        $manager = $this->userWithPermissions('core.users.view', 'core.users.assign-roles');
        $ok = Role::create(['name' => 'Modest', 'guard_name' => 'web']);
        $target = User::factory()->create();

        try {
            // Second id does not exist: the whole change must roll back.
            app(SyncUserRoles::class)->execute($manager, $target, [$ok->id, 999999]);
        } catch (DomainException) {
        }

        $this->assertCount(0, $target->refresh()->roles);
    }
}
