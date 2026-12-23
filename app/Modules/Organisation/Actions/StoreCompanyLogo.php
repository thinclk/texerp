<?php

namespace App\Modules\Organisation\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Organisation\Models\Company;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Validates then RE-ENCODES the logo as a PNG (max 400px wide, transparency kept), which strips
 * metadata and any embedded payload. Stored on the private disk and served by an authenticated route.
 * SVG is refused: it can carry script.
 */
class StoreCompanyLogo
{
    public const DISK = 'local';

    public const MAX_WIDTH = 400;

    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, Company $company, UploadedFile $file): Company
    {
        Gate::forUser($actor)->authorize('update', $company);
        Validator::make(['logo' => $file], ['logo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000']])->validate();

        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($image === false) {
            throw ValidationException::withMessages(['logo' => 'The image could not be read.']);
        }
        $w = imagesx($image);
        $h = imagesy($image);
        $nw = min($w, self::MAX_WIDTH);
        $nh = (int) round($h * $nw / $w);
        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagepng($out, null, 6);
        $bytes = (string) ob_get_clean();

        $path = 'company/logo-'.Str::random(16).'.png';
        Storage::disk(self::DISK)->put($path, $bytes);
        $this->delete($company);
        $company->forceFill(['logo_path' => $path])->save();

        $this->audit->record('org.company.logo_changed', $company, null, ['logo' => 'replaced'], $actor, $company->name);

        return $company;
    }

    public function remove(User $actor, Company $company): Company
    {
        Gate::forUser($actor)->authorize('update', $company);
        if ($company->logo_path) {
            $this->delete($company);
            $company->forceFill(['logo_path' => null])->save();
            $this->audit->record('org.company.logo_changed', $company, null, ['logo' => 'removed'], $actor, $company->name);
        }

        return $company;
    }

    private function delete(Company $company): void
    {
        if ($company->logo_path) {
            Storage::disk(self::DISK)->delete($company->logo_path);
        }
    }
}
