<?php

namespace App\Modules\Core\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\Auth\AttemptLogin;
use App\Modules\Core\Http\Requests\LoginRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('modules.core.auth.login');
    }

    public function store(LoginRequest $request, AttemptLogin $attempt): RedirectResponse
    {
        $attempt->execute($request, $request->validated('identifier'), $request->validated('password'), $request->boolean('remember'));

        return redirect()->intended(route('core.home'));
    }
}
