<?php

namespace App\Modules\Core\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\Auth\LogoutUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LogoutController extends Controller
{
    public function __invoke(Request $request, LogoutUser $logout): RedirectResponse
    {
        $logout->execute($request);

        return redirect()->route('core.auth.login')->with('success', 'You have been signed out.');
    }
}
