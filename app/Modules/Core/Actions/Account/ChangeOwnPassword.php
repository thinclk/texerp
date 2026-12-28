<?php

namespace App\Modules\Core\Actions\Account;

use App\Models\User;
use App\Modules\Core\Http\Middleware\EnsureSessionIsCurrent;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\PasswordRules;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ChangeOwnPassword
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @throws ValidationException */
    public function execute(User $user, string $current, string $new): void
    {
        if (! Hash::check($current, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }

        Validator::make(
            ['password' => $new],
            ['password' => ['required', 'string', PasswordRules::standard()]],
        )->after(function ($v) use ($current, $new) {
            if ($current === $new) {
                $v->errors()->add('password', 'The new password must be different from the current one.');
            }
        })->validate();

        $user->forceFill([
            'password' => $new,
            'must_change_password' => false,
            'remember_token' => Str::random(60),
            'sessions_revoked_at' => now(),
        ])->save();

        // Every other session is now older than sessions_revoked_at; keep THIS one signed in.
        if (request()->hasSession() && Auth::guard('web')->user()?->is($user)) {
            EnsureSessionIsCurrent::stamp(request());
            Auth::guard('web')->logoutOtherDevices($new);

            // logoutOtherDevices() only rehashes the password; AuthenticateSession normally records the new hash
            // in the session at the end of a request. A Livewire update request does not run that step for
            // this session, so record it here or the user would be signed out by their very next page load.
            request()->session()->put('password_hash_'.Auth::getDefaultDriver(), $user->getAuthPassword());
        }

        $this->audit->record('user.password_changed', $user, null, null, $user);
    }
}
