<?php

namespace App\Modules\Core\Actions\Auth;

use App\Models\User;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Services\AuditLogger;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ResetPasswordWithToken
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @throws ValidationException */
    public function execute(string $email, string $token, string $password): void
    {
        $status = Password::reset(
            ['email' => Str::lower(trim($email)), 'token' => $token, 'password' => $password, 'status' => UserStatus::Active->value, 'verified' => fn ($query) => $query->whereNotNull('email_verified_at')],
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password,
                    'must_change_password' => false,
                    'remember_token' => Str::random(60),
                    'sessions_revoked_at' => now(),
                ])->save();
                $this->audit->record('user.password_reset_by_token', $user, null, null, $user);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'This password reset link is invalid or has expired.']);
        }
    }
}
