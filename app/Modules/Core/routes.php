<?php

use App\Modules\Core\Http\Controllers\Auth\ForgotPasswordController;
use App\Modules\Core\Http\Controllers\Auth\LoginController;
use App\Modules\Core\Http\Controllers\Auth\LogoutController;
use App\Modules\Core\Http\Controllers\Auth\ResetPasswordController;
use App\Modules\Core\Http\Controllers\AvatarController;
use App\Modules\Core\Http\Controllers\HomeController;
use App\Modules\Core\Http\Controllers\ThemeController;
use App\Modules\Core\Http\Controllers\WorkspaceController;
use App\Modules\Core\Livewire;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Core module routes (names: core.<resource>.<action>)
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->name('core.auth.')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('forgot-password');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])->name('forgot-password.store');
    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'create'])->name('reset-password');
    Route::post('/reset-password', [ResetPasswordController::class, 'store'])->name('reset-password.store');
});

Route::post('/logout', LogoutController::class)->middleware('auth')->name('core.auth.logout');

Route::middleware(['auth', 'active', 'session.current', 'password.changed', 'locale', AuthenticateSession::class])->group(function () {
    Route::get('/', HomeController::class)->name('core.home');
    Route::get('/workspace/{workspace}', [WorkspaceController::class, 'show'])->where('workspace', '[a-z][a-z0-9-]*')->name('core.workspaces.show');

    Route::prefix('account')->name('core.account.')->group(function () {
        Route::get('/profile', Livewire\Account\Profile::class)->name('profile');
        Route::get('/password', Livewire\Account\ChangePassword::class)->name('password');
        Route::get('/appearance', Livewire\Account\Appearance::class)->name('appearance');
        Route::post('/theme', [ThemeController::class, 'update'])->name('theme.update');
    });
    Route::get('/avatars/{user}', [AvatarController::class, 'show'])->name('core.avatars.show');

    Route::prefix('admin')->group(function () {
        Route::middleware('can:core.users.view')->prefix('users')->name('core.users.')->group(function () {
            Route::get('/', Livewire\Users\Index::class)->name('index');
            Route::get('/create', Livewire\Users\Form::class)->middleware('can:core.users.create')->name('create');
            Route::get('/{user}', Livewire\Users\Show::class)->whereNumber('user')->name('show');
            Route::get('/{user}/edit', Livewire\Users\Form::class)->whereNumber('user')->name('edit');
        });

        Route::middleware('can:core.roles.view')->prefix('roles')->name('core.roles.')->group(function () {
            Route::get('/', Livewire\Roles\Index::class)->name('index');
            Route::get('/{role}', Livewire\Roles\Show::class)->whereNumber('role')->name('show');
        });

        Route::get('/activity-log', Livewire\Audit\Index::class)->middleware('can:core.audit.view')->name('core.audit.index');
        Route::get('/settings', Livewire\Settings\Index::class)->middleware('can:core.settings.view')->name('core.settings.index');
    });
});
