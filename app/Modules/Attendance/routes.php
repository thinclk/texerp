<?php

use App\Modules\Attendance\Livewire as Pages;
use App\Modules\Attendance\Masters\DeviceMaster;
use App\Modules\Organisation\Livewire\MasterIndex;
use App\Modules\Organisation\Livewire\MasterRecord;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'session.current', 'password.changed', 'locale', AuthenticateSession::class])
    ->prefix('hr/attendance')->group(function () {
        Route::get('/', Pages\Dashboard::class)->middleware('can:attendance.dashboard.view')->name('attendance.dashboard');
        Route::get('/daily', Pages\Records::class)->middleware('can:attendance.records.view')->name('attendance.records.index');
        Route::get('/daily/{record}', Pages\RecordPage::class)->whereNumber('record')->middleware('can:attendance.records.view')->name('attendance.records.show');
        Route::get('/check-ins', Pages\Checkins::class)->middleware('can:attendance.checkins.view')->name('attendance.checkins.index');
        Route::get('/imports', Pages\ImportPage::class)->middleware('can:attendance.checkins.import')->name('attendance.imports.index');
        Route::get('/processing', Pages\Processing::class)->middleware('can:attendance.records.process')->name('attendance.processing.index');
        Route::get('/exceptions', Pages\Exceptions::class)->middleware('can:attendance.exceptions.view')->name('attendance.exceptions.index');
        Route::get('/corrections', Pages\Corrections::class)->middleware('can:attendance.corrections.view')->name('attendance.corrections.index');
        Route::get('/reports', Pages\Reports::class)->middleware('can:attendance.reports.view')->name('attendance.reports.index');
        Route::get('/settings', Pages\SettingsPage::class)->middleware('can:attendance.settings.view')->name('attendance.settings.index');

        $master = DeviceMaster::key();
        Route::get('/devices', MasterIndex::class)->defaults('master', $master)->middleware('can:attendance.devices.view')->name('attendance.devices.index');
        Route::get('/devices/create', MasterRecord::class)->defaults('master', $master)->middleware('can:attendance.devices.create')->name('attendance.devices.create');
        Route::get('/devices/{record}', MasterRecord::class)->defaults('master', $master)->whereNumber('record')->middleware('can:attendance.devices.view')->name('attendance.devices.show');
    });
