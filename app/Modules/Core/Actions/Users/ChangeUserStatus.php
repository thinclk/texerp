<?php

namespace App\Modules\Core\Actions\Users;

use App\Models\User;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Activate / deactivate / suspend. Leaving "active" ends all of the user's sessions. */
class ChangeUserStatus
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LastSuperAdminGuard $lastSuperAdmin,
        private readonly RevokeUserAccess $revoke,
    ) {}

    public function execute(User $actor, User $target, UserStatus $status): User
    {
        Gate::forUser($actor)->authorize($status->ability(), $target);

        if ($actor->is($target)) {
            throw new DomainException('You cannot change the status of your own account.');
        }

        return DB::transaction(function () use ($actor, $target, $status) {
            // Re-read with a lock so the invariant check and the write are atomic.
            $target = User::query()->lockForUpdate()->findOrFail($target->getKey());
            $previous = $target->status;

            if ($previous === $status) {
                return $target;
            }
            if (! $status->canAuthenticate()) {
                $this->lastSuperAdmin->ensureAnotherActiveRemains($target);
            }

            $target->status = $status;
            $target->save();

            if (! $status->canAuthenticate()) {
                $this->revoke->execute($target);
            }

            $this->audit->record('user.status_changed', $target, ['status' => $previous], ['status' => $status], $actor);

            return $target;
        });
    }
}
