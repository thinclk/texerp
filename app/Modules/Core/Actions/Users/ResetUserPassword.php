<?php

namespace App\Modules\Core\Actions\Users;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\PasswordRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** Administrator-assisted reset: works with no email delivery at all. */
class ResetUserPassword
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RevokeUserAccess $revoke,
    ) {}

    /**
     * @param  string|null  $password  null generates a temporary password
     * @return string the plaintext temporary password — show once, never log or store
     */
    public function execute(User $actor, User $target, ?string $password = null, bool $requireChange = true): string
    {
        Gate::forUser($actor)->authorize('resetPassword', $target);

        $password ??= PasswordRules::generate();
        Validator::make(['password' => $password], ['password' => ['required', PasswordRules::standard()]])->validate();

        DB::transaction(function () use ($actor, $target, $password, $requireChange) {
            $target->password = $password;
            $target->must_change_password = $requireChange;
            $target->save();
            $this->revoke->execute($target);

            $this->audit->record('user.password_reset', $target, null, ['must_change_password' => $requireChange], $actor);
        });

        return $password;
    }
}
