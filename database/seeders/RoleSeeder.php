<?php

namespace Database\Seeders;

use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\PermissionCatalog;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the standard roles. Default permissions are granted ONLY when a role
 * is first created, so re-running never undoes an administrator's changes.
 * Future operational roles start empty; each module grants its own permissions.
 */
class RoleSeeder extends Seeder
{
    /** @var array<string, string> role => description */
    public const ROLES = [
        'Super Administrator' => 'Built-in owner role with every permission. Protected.',
        'Administrator' => 'Manages users, roles and permissions.',
        'Management' => 'Company management.',
        'HR Manager' => 'Human resources management.',
        'HR Officer' => 'Human resources operations.',
        'Accountant' => 'Accounting and finance.',
        'Production Manager' => 'Production management.',
        'Production Supervisor' => 'Shop-floor supervision.',
        'Storekeeper' => 'Stores and inventory.',
        'Sales Officer' => 'Sales operations.',
        'Purchasing Officer' => 'Purchasing operations.',
        'Quality Inspector' => 'Quality inspection.',
        'Employee' => 'Ordinary employee (self-service only).',
    ];

    public function run(): void
    {
        $this->call(PermissionSeeder::class);

        foreach (self::ROLES as $name => $description) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['description' => $description]);

            if ($name === config('tex.super_admin_role') && ! $role->is_protected) {
                $role->forceFill(['is_protected' => true])->save();
            }

            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($this->defaultsFor($name));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Minimum defaults for features that exist today. The Super Administrator holds everything
     * implicitly (Gate::before), so it stores no rows.
     *
     * @return list<string>
     */
    private function defaultsFor(string $role): array
    {
        return match ($role) {
            'Administrator' => [...PermissionCatalog::forModule('core'), ...PermissionCatalog::forModule('org')],
            default => [],
        };
    }
}
