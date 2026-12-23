<?php

namespace App\Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetUserLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->preferred_locale;

        if ($locale && array_key_exists($locale, config('tex.locales'))) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
