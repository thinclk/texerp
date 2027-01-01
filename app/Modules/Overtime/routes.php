<?php

use App\Modules\Organisation\Livewire\MasterIndex;
use App\Modules\Organisation\Livewire\MasterRecord;
use App\Modules\Overtime\Livewire\Management;
use App\Modules\Overtime\Masters\OvertimeRuleMaster;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'session.current', 'password.changed', 'locale', AuthenticateSession::class])
    ->prefix('hr/overtime')->group(function () {
        Route::get('/', Management::class)->middleware('can:overtime.claims.view')->name('overtime.claims.index');

        $master = OvertimeRuleMaster::key();
        Route::get('/rules', MasterIndex::class)->defaults('master', $master)->middleware('can:overtime.rules.view')->name('overtime.overtime-rules.index');
        Route::get('/rules/create', MasterRecord::class)->defaults('master', $master)->middleware('can:overtime.rules.create')->name('overtime.overtime-rules.create');
        Route::get('/rules/{record}', MasterRecord::class)->defaults('master', $master)->whereNumber('record')->middleware('can:overtime.rules.view')->name('overtime.overtime-rules.show');
    });
