<?php

namespace App\Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Re-checks the account status on EVERY authenticated request (including
 * Livewire updates), so deactivating or suspending a user cuts off an already
 * signed-in session at its next request regardless of session driver.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isActive()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                abort(401, 'Your account is no longer active.');
            }

            return redirect()->route('core.auth.login')
                ->withErrors(['identifier' => 'Your account is no longer active. Contact an administrator.']);
        }

        return $next($request);
    }
}
