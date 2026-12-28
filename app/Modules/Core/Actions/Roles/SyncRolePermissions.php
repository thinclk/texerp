<?php

namespace App\Modules\Core\Actions\Roles;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\PrivilegeGuard;
use App\Modules\Core\Support\PermissionCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class SyncRolePermissions
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PrivilegeGuard $guard,
    ) {}

    /** @param  array<int, string>  $permissionNames  the COMPLETE desired set */
    public function execute(User $actor, Role $role, array $permissionNames): Role
    {
        Gate::forUser($actor)->authorize('assignPermissions', $role);

        if ($role->isProtected()) {
            throw new DomainException('The protected role "'.$role->name.'" holds every permission implicitly and cannot be edited.');
        }

        $permissionNames = Validator::make(['permissions' => $permissionNames], [
            'permissions' => ['array'],
            'permissions.*' => ['required', 'string', 'max:150'],
        ])->validate()['permissions'];

        $requested = collect($permissionNames)->unique()->values();
        $unknown = $requested->reject(fn ($n) => PermissionCatalog::exists($n));
        if ($unknown->isNotEmpty()) {
            throw new DomainException('Unknown permission(s): '.$unknown->implode(', '));
        }

        return DB::transaction(function () use ($actor, $role, $requested) {
            $current = $role->permissions()->pluck('name');
            $added = $requested->diff($current)->values();
            $removed = $current->diff($requested)->values();

            if ($added->isEmpty() && $removed->isEmpty()) {
                return $role;
            }
            // You can only hand out permissions you hold yourself.
            if (! $this->guard->canGrant($actor, $added)) {
                throw new AuthorizationException('You cannot grant permissions you do not hold yourself.');
            }

            $permissions = Permission::query()->where('guard_name', 'web')->whereIn('name', $requested)->get();
            $role->syncPermissions($permissions);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $this->audit->record('role.permissions_changed', $role, ['removed' => $removed->all()], ['added' => $added->all()], $actor);

            return $role;
        });
    }
}
