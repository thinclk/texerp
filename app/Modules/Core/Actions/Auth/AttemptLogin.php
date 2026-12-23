<?php

namespace App\Modules\Core\Actions\Auth;

use App\Models\User;
use App\Modules\Core\Http\Middleware\EnsureSessionIsCurrent;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AttemptLogin
{
    private static ?string $dummyHash = null;

    public function __construct(private readonly AuditLogger $audit, private readonly Settings $settings) {}

    /**
     * Three independent throttles apply; any one of them locks the attempt out:
     *  - identifier + IP  (guessing one account from one place)
     *  - identifier       (distributed guessing of one account)
     *  - IP               (one place spraying many accounts)
     * They are enforced identically for unknown identifiers, so lockouts do not reveal which accounts exist.
     *
     * @param  string  $identifier  username or email address
     *
     * @throws ValidationException
     */
    public function execute(Request $request, string $identifier, string $password, bool $remember = false): User
    {
        $identifier = Str::lower(trim($identifier));
        $fingerprint = $this->fingerprint($identifier);
        $limits = $this->limits($fingerprint, (string) $request->ip());

        foreach ($limits as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = RateLimiter::availableIn($key);
                $this->audit->record('auth.login_locked', null, null, ['identifier_fingerprint' => $fingerprint], null);

                throw ValidationException::withMessages([
                    'identifier' => "Too many sign-in attempts. Try again in {$seconds} seconds.",
                ])->status(429);
            }
        }

        $user = $this->find($identifier);

        // Always run a hash comparison so response time does not reveal whether the account exists.
        $passwordOk = $user
            ? Hash::check($password, $user->password)
            : (Hash::check($password, self::$dummyHash ??= Hash::make('dummy-password')) && false);

        if (! $user || ! $passwordOk) {
            $this->hit($limits);
            $this->audit->record('auth.login_failed', $user, null, ['identifier_fingerprint' => $fingerprint], null);

            throw ValidationException::withMessages(['identifier' => 'These credentials do not match our records.']);
        }

        if (! $user->status->canAuthenticate()) {
            $this->hit($limits);
            $this->audit->record('auth.login_blocked', $user, null, ['status' => $user->status], null);

            throw ValidationException::withMessages([
                'identifier' => 'This account is '.Str::lower($user->status->label()).'. Contact an administrator.',
            ]);
        }

        // Success clears the account-specific counters only; the per-IP counter keeps counting.
        foreach (array_keys($limits) as $key) {
            if (! str_starts_with($key, 'login:ip:')) {
                RateLimiter::clear($key);
            }
        }

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        EnsureSessionIsCurrent::stamp($request);

        $user->forceFill(['last_login_at' => Carbon::now()])->save();
        $this->audit->record('auth.login', $user, null, null, $user);

        return $user;
    }

    /** @return array<string, int> rate-limiter key => maximum attempts */
    private function limits(string $fingerprint, string $ip): array
    {
        return [
            'login:pair:'.$fingerprint.'|'.$ip => $this->settings->get('auth_max_login_attempts'),
            'login:account:'.$fingerprint => $this->settings->get('auth_max_attempts_per_account'),
            'login:ip:'.$ip => $this->settings->get('auth_max_attempts_per_ip'),
        ];
    }

    /** @param  array<string, int>  $limits */
    private function hit(array $limits): void
    {
        foreach (array_keys($limits) as $key) {
            RateLimiter::hit($key, $this->settings->get('auth_lockout_seconds'));
        }
    }

    private function find(string $identifier): ?User
    {
        // Usernames never contain "@", so the form of the identifier decides which column to use.
        return str_contains($identifier, '@')
            ? User::query()->where('email', $identifier)->first()
            : User::query()->where('username', $identifier)->first();
    }

    /**
     * Keyed fingerprint of whatever was typed in the identifier box. The raw value is NEVER
     * stored or logged — a password typed into the wrong field can look exactly like a username
     * or email. The same input gives the same fingerprint, which is enough to correlate attacks.
     */
    private function fingerprint(string $identifier): string
    {
        return substr(hash_hmac('sha256', $identifier, (string) config('app.key')), 0, 16);
    }
}
