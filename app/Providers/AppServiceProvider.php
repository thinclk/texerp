<?php

namespace App\Providers;

use App\Support\PeriodLocks;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PeriodLocks::class);
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // A proxy chain (CDN, then Coolify) may reach the container over plain HTTP, so the scheme cannot be
        // read from the request. An https APP_URL is the statement that the site is served over HTTPS.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
