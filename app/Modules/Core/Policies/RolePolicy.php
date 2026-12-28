<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Services\PrivilegeGuard;

class RolePolicy
{
    public function __construct(private readonly PrivilegeGuard $guard) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('core.roles.view');
    }

    public function view(User $actor, Role $role): bool
    {
        return $actor->can('core.roles.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('core.roles.create');
    }

    public function update(User $actor, Role $role): bool
    {
        return $actor->can('core.roles.update') && $this->guard->canManageRole($actor, $role);
    }

    public function delete(User $actor, Role $role): bool
    {
        return $actor->can('core.roles.delete') && ! $role->isProtected() && $this->guard->canManageRole($actor, $role);
    }

    /** Changing which permissions a role holds. */
    public function assignPermissions(User $actor, Role $role): bool
    {
        return $actor->can('core.permissions.assign')
            && ! $role->isProtected()
            && $this->guard->canManageRole($actor, $role)
            // Nobody edits the permissions of a role they hold themselves.
            && ! $actor->hasRole($role->name);
    }
}
