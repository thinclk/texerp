<?php

use App\Modules\Organisation\Http\Controllers\CompanyLogoController;
use App\Modules\Organisation\Livewire\AccessIndex;
use App\Modules\Organisation\Livewire\CompanyRecord;
use App\Modules\Organisation\Livewire\MasterIndex;
use App\Modules\Organisation\Livewire\MasterRecord;
use App\Modules\Organisation\Masters\Masters;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'session.current', 'password.changed', 'locale', AuthenticateSession::class])
    ->prefix('admin')->group(function () {
        Route::get('/access', AccessIndex::class)->middleware('can:org.access-scopes.manage')->name('org.access.index');

        Route::prefix('organisation')->group(function () {
            Route::get('/company', CompanyRecord::class)->middleware('can:org.company.view')->name('org.company.show');
            Route::get('/company/logo', CompanyLogoController::class)->name('org.company.logo');

            foreach (Masters::all() as $key => $master) {
                if ($master::routePrefix() !== 'org') {
                    continue;
                }
                $permission = $master::permission();

                Route::get("/{$key}", MasterIndex::class)->defaults('master', $key)->middleware("can:{$permission}.view")->name("org.{$key}.index");
                Route::get("/{$key}/create", MasterRecord::class)->defaults('master', $key)->middleware("can:{$permission}.create")->name("org.{$key}.create");
                Route::get("/{$key}/{record}", MasterRecord::class)->defaults('master', $key)->whereNumber('record')->middleware("can:{$permission}.view")->name("org.{$key}.show");
            }
        });
    });
