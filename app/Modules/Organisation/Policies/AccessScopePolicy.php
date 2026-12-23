<?php

namespace App\Modules\Organisation\Policies;

use App\Models\User;
use App\Modules\Core\Services\PrivilegeGuard;

/**
 * Managing another user's organisation scope. Registered for UserAccessScope:
 *   Gate::forUser($actor)->authorize('manage', [UserAccessScope::class, $target]).
 * The finer "cannot grant beyond your own scope" rules live in SetUserAccessScope.
 */
class AccessScopePolicy
{
    public function __construct(private readonly PrivilegeGuard $guard) {}

    public function manage(User $actor, User $target): bool
    {
        return $actor->can('org.access-scopes.manage')
            && $actor->isNot($target)              // nobody widens (or narrows) their own scope
            && $this->guard->canManageUser($actor, $target);
    }
}
