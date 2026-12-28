<?php

namespace App\Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forces accounts flagged must_change_password to the change-password page before
 * anything else. Only that page and logout are exempt.
 *
 * There is deliberately NO exemption keyed on request headers (such as X-Livewire):
 * a client controls its headers. Livewire update requests are covered because this
 * class is registered as persistent middleware, which Livewire re-evaluates against
 * the route of the page that hosts the component.
 */
class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password
            && ! $request->routeIs('core.account.password', 'core.auth.logout')) {
            return redirect()->route('core.account.password')
                ->with('warning', 'You must set a new password before continuing.');
        }

        return $next($request);
    }
}
