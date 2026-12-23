<?php

namespace App\Modules\Core\Actions\Auth;

use App\Modules\Core\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LogoutUser
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(Request $request): void
    {
        $user = $request->user();
        if ($user) {
            $this->audit->record('auth.logout', $user, null, null, $user);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
