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
        // TLS ends at the reverse proxy (Coolify), which is the only way in to the container. Without this,
        // Laravel sees plain HTTP and builds http:// URLs that the browser blocks. X-Forwarded-Host is not trusted.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT);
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
