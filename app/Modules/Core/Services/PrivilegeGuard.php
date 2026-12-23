<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Models\Role;
use Illuminate\Support\Collection;

/**
 * Privilege-escalation rules. An administrator may only manage (assign,
 * edit) what they themselves are entitled to:
 *
 *  - a role is manageable when every permission it holds is also held by the actor;
 *  - the protected Super Administrator role is manageable only by a Super Administrator;
 *  - a user is manageable when they are not a Super Administrator (unless the
 *    actor is one) and every role they hold is manageable.
 */
class PrivilegeGuard
{
    public function isSuperAdmin(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    /** @return Collection<int, string> */
    public function permissionsOf(User $user): Collection
    {
        return $user->getAllPermissions()->pluck('name');
    }

    public function canManageRole(User $actor, Role $role): bool
    {
        if ($this->isSuperAdmin($actor)) {
            return true;
        }
        if ($role->isProtected() || $role->isSuperAdmin()) {
            return false;
        }

        return $this->covers($actor, $role->permissions->pluck('name')->all());
    }

    /** @param  iterable<string>  $permissions */
    public function canGrant(User $actor, iterable $permissions): bool
    {
        return $this->isSuperAdmin($actor) || $this->covers($actor, collect($permissions)->all());
    }

    public function canManageUser(User $actor, User $target): bool
    {
        if ($this->isSuperAdmin($actor)) {
            return true;
        }
        if ($this->isSuperAdmin($target)) {
            return false;
        }

        return $target->roles->every(fn (Role $role) => $this->canManageRole($actor, $role));
    }

    /** Roles the actor is allowed to hand out. @return Collection<int, Role> */
    public function assignableRoles(User $actor): Collection
    {
        return Role::query()->with('permissions')->orderBy('name')->get()
            ->filter(fn (Role $role) => $this->canManageRole($actor, $role))->values();
    }

    /** @param  array<int, string>  $permissions */
    private function covers(User $actor, array $permissions): bool
    {
        return collect($permissions)->diff($this->permissionsOf($actor))->isEmpty();
    }
}
