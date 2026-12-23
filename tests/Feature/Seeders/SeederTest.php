<?php

namespace Tests\Feature\Seeders;

use App\Models\User;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SeederTest extends TestCase
{
    private const STRONG = 'Initial-Admin#2026x';

    private function adminConfig(array $overrides = []): void
    {
        config(['tex.admin' => $overrides + [
            'name' => 'Tex Administrator', 'username' => 'admin', 'email' => 'admin@example.test',
            'password' => self::STRONG, 'must_change_password' => true,
        ]]);
    }

    public function test_initial_administrator_is_created_securely(): void
    {
        $this->adminConfig();
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('username', 'admin')->firstOrFail();
        $this->assertTrue($admin->hasRole('Super Administrator'));
        $this->assertTrue($admin->isActive());
        $this->assertTrue($admin->must_change_password);
        $this->assertTrue(Hash::check(self::STRONG, $admin->password));
        $this->assertStringNotContainsString(self::STRONG, $admin->getRawOriginal('password'));
        // the password never reaches the audit trail
        $this->assertStringNotContainsString(self::STRONG, AuditLog::all()->toJson());
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.created', 'entity_label' => 'admin']);
    }

    public function test_first_login_change_can_be_disabled_and_email_is_optional(): void
    {
        $this->adminConfig(['email' => null, 'must_change_password' => false]);
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('username', 'admin')->firstOrFail();
        $this->assertNull($admin->email);
        $this->assertFalse($admin->must_change_password);
    }

    public function test_seeding_is_idempotent_and_never_resets_the_admin_password(): void
    {
        $this->adminConfig();
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('username', 'admin')->firstOrFail();
        $admin->forceFill(['password' => 'Changed-By-Admin-9', 'must_change_password' => false])->save();
        $counts = [User::count(), Role::count(), Permission::count()];

        // Re-run with a DIFFERENT password in the environment.
        $this->adminConfig(['password' => 'Different-Env-Pass#77']);
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame($counts, [User::count(), Role::count(), Permission::count()]);
        $admin->refresh();
        $this->assertTrue(Hash::check('Changed-By-Admin-9', $admin->password));
        $this->assertFalse($admin->must_change_password);
    }

    public function test_missing_or_weak_password_is_reported_without_revealing_it(): void
    {
        $this->adminConfig(['password' => null]);
        try {
            $this->seed(DatabaseSeeder::class);
            $this->fail('expected failure');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('TEX_ADMIN_PASSWORD', $e->getMessage());
        }

        $this->adminConfig(['password' => 'weakpass']);
        try {
            $this->seed(SuperAdminSeeder::class);
            $this->fail('expected failure');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('TEX_ADMIN_PASSWORD', $e->getMessage());
            $this->assertStringNotContainsString('weakpass', $e->getMessage());
        }
        $this->assertSame(0, User::count());
    }

    public function test_an_unrelated_existing_account_is_never_promoted(): void
    {
        $this->seed(RoleSeeder::class);
        $existing = User::factory()->create(['username' => 'admin']);
        $this->adminConfig();

        try {
            $this->seed(SuperAdminSeeder::class);
            $this->fail('expected failure');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString(self::STRONG, $e->getMessage());
        }

        $this->assertFalse($existing->refresh()->hasRole('Super Administrator'));
    }

    public function test_an_existing_super_administrator_means_nothing_is_created(): void
    {
        $this->seed(RoleSeeder::class);
        $this->superAdmin();
        $this->adminConfig(['username' => 'second.admin']);

        $this->seed(SuperAdminSeeder::class);

        $this->assertDatabaseMissing('users', ['username' => 'second.admin']);
    }

    public function test_seeders_never_overwrite_custom_role_permissions_or_delete_custom_permissions(): void
    {
        $this->seed(RoleSeeder::class);
        Permission::findOrCreate('custom.thing.do', 'web');
        $administrator = Role::findByName('Administrator', 'web');
        $administrator->revokePermissionTo('core.users.create');
        $employee = Role::findByName('Employee', 'web');
        $employee->givePermissionTo('core.users.view');
        $employee->update(['description' => 'My own wording']);

        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->assertFalse($administrator->refresh()->hasPermissionTo('core.users.create'));
        $this->assertTrue($employee->refresh()->hasPermissionTo('core.users.view'));
        $this->assertSame('My own wording', $employee->description);
        $this->assertDatabaseHas('permissions', ['name' => 'custom.thing.do']);
        $this->assertSame(13, Role::count());
    }

    public function test_demo_seeder_refuses_to_run_outside_development(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);
        try {
            $this->app->make(DemoUserSeeder::class)->run();
        } finally {
            $this->assertSame(0, User::count());
        }
    }

    public function test_demo_seeder_works_in_testing_and_is_not_part_of_the_default_seed(): void
    {
        $this->adminConfig();
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseMissing('users', ['username' => 'demo.hr']);

        config(['tex.demo_password' => 'Demo-Password-123']);
        $this->seed(DemoUserSeeder::class);
        $this->seed(DemoUserSeeder::class); // idempotent

        $this->assertSame(4, User::where('username', 'like', 'demo.%')->count());
        $this->assertTrue(User::where('username', 'demo.hr')->first()->hasRole('HR Manager'));
        $this->assertFalse(User::where('username', 'like', 'demo.%')->get()->contains(fn ($u) => $u->isSuperAdmin()));
    }
}
