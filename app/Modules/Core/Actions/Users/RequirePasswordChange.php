<?php

namespace App\Modules\Core\Actions\Users;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use Illuminate\Support\Facades\Gate;

class RequirePasswordChange
{
    public function __construct(private readonly AuditLogger $audit, private readonly RevokeUserAccess $revoke) {}

    public function execute(User $actor, User $target): void
    {
        Gate::forUser($actor)->authorize('resetPassword', $target);

        $target->forceFill(['must_change_password' => true])->save();
        $this->revoke->execute($target);
        $this->audit->record('user.password_change_required', $target, ['must_change_password' => false], ['must_change_password' => true], $actor);
    }
}
