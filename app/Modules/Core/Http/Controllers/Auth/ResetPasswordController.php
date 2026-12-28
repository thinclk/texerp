<?php

namespace App\Modules\Core\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\Auth\ResetPasswordWithToken;
use App\Modules\Core\Http\Requests\ResetPasswordRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ResetPasswordController extends Controller
{
    public function create(Request $request, string $token): View
    {
        return view('modules.core.auth.reset-password', ['token' => $token, 'email' => $request->query('email', '')]);
    }

    public function store(ResetPasswordRequest $request, ResetPasswordWithToken $action): RedirectResponse
    {
        $action->execute($request->validated('email'), $request->validated('token'), $request->validated('password'));

        return redirect()->route('core.auth.login')->with('success', 'Your password has been reset. Sign in with the new password.');
    }
}
