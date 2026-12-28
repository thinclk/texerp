<?php

namespace App\Modules\Core\Actions\Users;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\PrivilegeGuard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\PermissionRegistrar;

class SyncUserRoles
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PrivilegeGuard $guard,
        private readonly LastSuperAdminGuard $lastSuperAdmin,
    ) {}

    /** @param  array<int, int|string>  $roleIds  the COMPLETE set of roles the user should hold */
    public function execute(User $actor, User $target, array $roleIds): User
    {
        // A user being created has no prior state to check against: authorise as an assignment either way.
        Gate::forUser($actor)->authorize('assignRoles', $target);

        return $this->assign($actor, $target, $roleIds, audit: true);
    }

    /** @internal shared with CreateUser (which has already authorised creation). */
    public function assign(User $actor, User $target, array $roleIds, bool $audit): User
    {
        if ($target->exists && $actor->is($target)) {
            throw new AuthorizationException('You cannot change your own roles.');
        }
        if (! $actor->can('core.users.assign-roles')) {
            throw new AuthorizationException('You are not allowed to assign roles.');
        }

        // Enforced here (not in the UI) so API and import callers get the same guarantees.
        $roleIds = array_values(array_unique(array_map('intval', Validator::make(['roles' => $roleIds], [
            'roles' => ['array'],
            'roles.*' => ['required', 'integer', 'min:1'],
        ])->validate()['roles'])));

        return DB::transaction(function () use ($actor, $target, $roleIds, $audit) {
            $requested = Role::query()->with('permissions')->whereIn('id', $roleIds)->get();
            if ($requested->count() !== count($roleIds)) {
                throw new DomainException('One or more selected roles no longer exist.');
            }

            $current = $target->exists ? $target->roles()->with('permissions')->get() : collect();
            $added = $requested->diff($current);
            $removed = $current->diff($requested);

            // Escalation guard: every role handed out OR taken away must be within the actor's remit.
            foreach ($added->merge($removed) as $role) {
                if (! $this->guard->canManageRole($actor, $role)) {
                    throw new AuthorizationException("You are not allowed to assign or remove the role \"{$role->name}\".");
                }
            }

            if ($removed->contains(fn (Role $r) => $r->isSuperAdmin())) {
                $this->lastSuperAdmin->ensureAnotherActiveRemains($target);
            }

            $before = $current->pluck('name')->sort()->values()->all();
            $target->syncRoles($requested);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $after = $requested->pluck('name')->sort()->values()->all();

            if ($audit && $before !== $after) {
                $this->audit->record('user.roles_changed', $target, ['roles' => $before], ['roles' => $after], $actor);
            }

            return $target;
        });
    }
}
