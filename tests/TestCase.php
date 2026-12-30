<?php

namespace Tests;

use App\Models\User;
use App\Modules\Core\Http\Middleware\EnsureSessionIsCurrent;
use App\Modules\Core\Models\Role;
use App\Modules\Organisation\Services\CompanySettings;
use Database\Seeders\OrganisationSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    private static int $roleCounter = 0;

    /**
     * Refuse to run against anything that is not a dedicated *_test database:
     * RefreshDatabase runs migrate:fresh, which would wipe real data.
     */
    public function createApplication(): Application
    {
        $app = require Application::inferBasePath().'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");
        if ($connection !== 'sqlite' && ! str_ends_with($database, '_test')) {
            throw new RuntimeException("Refusing to run tests against database \"{$database}\". Tests need a dedicated database whose name ends in _test (see phpunit.xml).");
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Feature tests must not depend on compiled frontend assets.
        $this->withoutVite();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Never inherit the developer's .env value in a test run.
        config(['tex.initial_admin_password' => 'Synthetic-Test-Admin-1!']);
    }

    /** A user whose single custom role holds exactly the given permissions. */
    protected function userWithPermissions(string ...$permissions): User
    {
        $role = Role::create(['name' => 'Test role '.++self::$roleCounter, 'guard_name' => 'web']);
        foreach ($permissions as $permission) {
            $role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        $user = User::factory()->create();
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    /** Read a protected property of a Livewire component (state that is intentionally not public). */
    protected function protectedProperty($component, string $name): mixed
    {
        $property = new \ReflectionProperty($component->instance(), $name);

        return $property->getValue($component->instance());
    }

    /** Session data that marks a request as belonging to a session issued right now. */
    protected function freshSession(): array
    {
        return [EnsureSessionIsCurrent::KEY => now()->getTimestamp()];
    }

    /** Seeds the Bluetex organisation structure (company, divisions, departments, ...). */
    protected function seedOrganisation(): void
    {
        (new OrganisationSeeder)->run();
        app(CompanySettings::class)->forget();
    }

    protected function superAdmin(): User
    {
        $role = Role::firstOrCreate(['name' => config('tex.super_admin_role'), 'guard_name' => 'web'], ['is_protected' => true]);
        $role->forceFill(['is_protected' => true])->save();

        $user = User::factory()->create();
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }
}
