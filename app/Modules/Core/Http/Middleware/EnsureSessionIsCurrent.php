<?php

namespace App\Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects sessions that were issued before the account's access was revoked
 * (deactivation, suspension, password reset, forced change). Unlike deleting
 * stored sessions this works with every session driver, and it keeps old
 * sessions dead even after the account is reactivated.
 */
class EnsureSessionIsCurrent
{
    public const KEY = 'tex.session_issued_at';

    /** Record when this session was authenticated. */
    public static function stamp(Request $request): void
    {
        $request->session()->put(self::KEY, now()->getTimestamp());
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->sessions_revoked_at !== null && $request->hasSession()) {
            $issued = (int) $request->session()->get(self::KEY, 0);

            // A session rebuilt from a remember-me cookie has no stamp. Revocation rotates the remember
            // token, so a cookie that still authenticates was necessarily issued after the revocation.
            if ($issued === 0 && Auth::guard('web')->viaRemember()) {
                self::stamp($request);
                $issued = (int) $request->session()->get(self::KEY);
            }

            if ($issued < $user->sessions_revoked_at->getTimestamp()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                    abort(401, 'Your session has ended. Sign in again.');
                }

                return redirect()->route('core.auth.login')
                    ->withErrors(['identifier' => 'Your session has ended. Please sign in again.']);
            }
        }

        return $next($request);
    }
}
