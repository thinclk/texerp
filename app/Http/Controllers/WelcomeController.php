<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Throwable;

class WelcomeController extends Controller
{
    public function __invoke(): View
    {
        $isProduction = app()->isProduction();

        return view('welcome', [
            'appName' => config('app.name'),
            'companyName' => config('tex.company.name'),
            'version' => config('tex.version'),
            'environment' => app()->environment(),
            // Diagnostics are hidden in production to avoid disclosing internals.
            'diagnostics' => $isProduction ? null : [
                'Laravel' => app()->version(),
                'PHP' => PHP_VERSION,
                'Time zone' => config('app.timezone'),
                'Database' => $this->databaseStatus(),
            ],
        ]);
    }

    private function databaseStatus(): string
    {
        try {
            DB::connection()->getPdo();

            return 'Connected';
        } catch (Throwable) {
            return 'Not connected';
        }
    }
}
