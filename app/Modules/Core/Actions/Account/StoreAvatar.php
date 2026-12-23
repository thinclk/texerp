<?php

namespace App\Modules\Core\Actions\Account;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Validates the upload, then RE-ENCODES it as a 256x256 JPEG. Re-encoding
 * discards EXIF/metadata and any embedded payload. Files go to the private
 * "local" disk (never the public storage link) and are served through an
 * authenticated route.
 */
class StoreAvatar
{
    public const DISK = 'local';

    public const SIZE = 256;

    public function execute(User $user, UploadedFile $file): User
    {
        Validator::make(['avatar' => $file], [
            'avatar' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000'],
        ])->validate();

        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($image === false) {
            throw ValidationException::withMessages(['avatar' => 'The image could not be read.']);
        }

        $w = imagesx($image);
        $h = imagesy($image);
        $side = min($w, $h);
        $square = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($square, 0, 0, imagecolorallocate($square, 255, 255, 255));
        imagecopyresampled($square, $image, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), self::SIZE, self::SIZE, $side, $side);

        ob_start();
        imagejpeg($square, null, 85);
        $bytes = (string) ob_get_clean();

        $path = 'avatars/'.$user->getKey().'-'.Str::random(16).'.jpg';
        Storage::disk(self::DISK)->put($path, $bytes);

        $this->deleteStored($user);
        $user->forceFill(['avatar_path' => $path])->save();

        return $user;
    }

    public function remove(User $user): User
    {
        $this->deleteStored($user);
        $user->forceFill(['avatar_path' => null])->save();

        return $user;
    }

    private function deleteStored(User $user): void
    {
        if ($user->avatar_path) {
            Storage::disk(self::DISK)->delete($user->avatar_path);
        }
    }
}
