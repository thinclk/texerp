<?php

namespace App\Modules\Core\Actions\Auth;

use App\Modules\Core\Enums\UserStatus;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Self-service reset by email. Disabled until mail delivery AND email verification
 * have been implemented and verified (config tex.auth.email_recovery). Even then a
 * link is only sent to an ACTIVE account whose address is VERIFIED, because an
 * address an administrator or user merely typed in proves nothing about its owner.
 * The caller always shows the same neutral message so account existence is never revealed.
 */
class SendPasswordResetLink
{
    public function enabled(): bool
    {
        return (bool) config('tex.auth.email_recovery');
    }

    public function execute(string $email): void
    {
        if (! $this->enabled()) {
            return;
        }

        Password::sendResetLink([
            'email' => Str::lower(trim($email)),
            'status' => UserStatus::Active->value,
            'verified' => fn ($query) => $query->whereNotNull('email_verified_at'),
        ]);
    }
}
