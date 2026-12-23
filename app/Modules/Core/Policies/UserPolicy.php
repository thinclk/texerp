<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Services\PrivilegeGuard;

/**
 * Super Administrators bypass policies via Gate::before, so invariants that
 * must hold for everyone (no self status/role changes, last super admin) are
 * ALSO enforced inside the Actions.
 */
class UserPolicy
{
    public function __construct(private readonly PrivilegeGuard $guard) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('core.users.view');
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->can('core.users.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('core.users.create');
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->can('core.users.update') && $this->manageable($actor, $target);
    }

    public function activate(User $actor, User $target): bool
    {
        return $actor->can('core.users.activate') && $this->managesOther($actor, $target);
    }

    public function deactivate(User $actor, User $target): bool
    {
        return $actor->can('core.users.deactivate') && $this->managesOther($actor, $target);
    }

    public function suspend(User $actor, User $target): bool
    {
        return $actor->can('core.users.suspend') && $this->managesOther($actor, $target);
    }

    public function resetPassword(User $actor, User $target): bool
    {
        return $actor->can('core.users.reset-password') && $this->managesOther($actor, $target);
    }

    public function assignRoles(User $actor, User $target): bool
    {
        return $actor->can('core.users.assign-roles') && $this->managesOther($actor, $target);
    }

    private function manageable(User $actor, User $target): bool
    {
        // Editing your own name/email is fine; others must be within your remit.
        return $actor->is($target) || $this->guard->canManageUser($actor, $target);
    }

    private function managesOther(User $actor, User $target): bool
    {
        return $actor->isNot($target) && $this->guard->canManageUser($actor, $target);
    }
}
