<?php

namespace App\Modules\Core\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\Auth\SendPasswordResetLink;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ForgotPasswordController extends Controller
{
    public function create(SendPasswordResetLink $action): View
    {
        return view('modules.core.auth.forgot-password', ['emailRecovery' => $action->enabled()]);
    }

    public function store(Request $request, SendPasswordResetLink $action): RedirectResponse
    {
        abort_unless($action->enabled(), 404);
        $data = $request->validate(['email' => ['required', 'email']]);

        $action->execute($data['email']);

        // Neutral on purpose: never reveal whether an address belongs to an account.
        return back()->with('success', 'If that address belongs to an active account, a reset link has been sent.');
    }
}
