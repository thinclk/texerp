<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Actions\Account\StoreAvatar;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Serves private avatar files to signed-in users only (never via the public disk). */
class AvatarController extends Controller
{
    public function show(User $user): Response
    {
        abort_unless($user->avatar_path && Storage::disk(StoreAvatar::DISK)->exists($user->avatar_path), 404);

        return Storage::disk(StoreAvatar::DISK)->response($user->avatar_path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
