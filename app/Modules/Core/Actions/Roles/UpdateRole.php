<?php

namespace App\Modules\Core\Actions\Roles;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\RoleRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\PermissionRegistrar;

class UpdateRole
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, Role $role, string $name, ?string $description = null): Role
    {
        Gate::forUser($actor)->authorize('update', $role);

        $name = trim($name);
        $description = $description === null ? null : trim($description);
        if ($role->isProtected() && $name !== $role->name) {
            throw new DomainException('The protected role "'.$role->name.'" cannot be renamed.');
        }

        ['name' => $name, 'description' => $description] = Validator::make(
            ['name' => $name, 'description' => $description],
            RoleRules::rules($role->getKey()),
        )->validate() + ['description' => null];

        return DB::transaction(function () use ($actor, $role, $name, $description) {
            $before = ['name' => $role->name, 'description' => $role->description];
            $role->fill(['name' => $name, 'description' => $description ? trim($description) : null]);
            if (! $role->isDirty()) {
                return $role;
            }
            $role->save();
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            [$old, $new] = $this->audit->diff($before, ['name' => $role->name, 'description' => $role->description]);
            $this->audit->record('role.updated', $role, $old, $new, $actor);

            return $role;
        });
    }
}
