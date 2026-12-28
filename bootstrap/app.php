<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // TLS ends at the reverse proxy (Coolify/Traefik), which is the only route to the container.
        // Without this, URLs are generated as http and every user shares the proxy's IP address.
        $middleware->trustProxies(at: '*');

        $middleware->redirectGuestsTo(fn () => route('core.auth.login'));
        $middleware->redirectUsersTo(fn () => route('core.home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never flash secrets back into the session on validation errors (Laravel already omits the
        // first three; the rest are this application's own field names, including Livewire properties).
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'newPassword', 'new_password', 'token']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
