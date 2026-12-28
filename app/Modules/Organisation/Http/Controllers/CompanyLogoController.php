<?php

namespace App\Modules\Organisation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organisation\Actions\StoreCompanyLogo;
use App\Modules\Organisation\Services\CompanySettings;
use Illuminate\Support\Facades\Storage;

/** Serves the (private) company logo to any signed-in user; it appears in the application header. */
class CompanyLogoController extends Controller
{
    public function __invoke(CompanySettings $settings)
    {
        $path = $settings->current()?->logo_path;
        abort_unless($path && Storage::disk(StoreCompanyLogo::DISK)->exists($path), 404);

        return Storage::disk(StoreCompanyLogo::DISK)->response($path, null, [
            'Content-Type' => 'image/png',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
