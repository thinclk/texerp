<?php

use App\Modules\Attendance\Livewire as Pages;
use App\Modules\Attendance\Masters\DeviceMaster;
use App\Modules\Attendance\Services\AttendanceReports;
use App\Modules\Organisation\Livewire\MasterIndex;
use App\Modules\Organisation\Livewire\MasterRecord;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'session.current', 'password.changed', 'locale', AuthenticateSession::class])
    ->prefix('hr/attendance')->group(function () {
        Route::get('/', Pages\Dashboard::class)->middleware('can:attendance.dashboard.view')->name('attendance.dashboard');
        Route::get('/daily', Pages\Records::class)->middleware('can:attendance.records.view')->name('attendance.records.index');
        Route::get('/daily/{record}', Pages\RecordPage::class)->whereNumber('record')->middleware('can:attendance.records.view')->name('attendance.records.show');
        Route::get('/check-ins', Pages\Checkins::class)->middleware('can:attendance.checkins.view')->name('attendance.checkins.index');
        Route::get('/imports', Pages\ImportPage::class)->middleware('can:attendance.checkins.import')->name('attendance.imports.index');
        Route::get('/processing', Pages\ProcessingHub::class)->middleware('can:attendance.processing.access')->name('attendance.processing.index');
        // Former separate pages are tabs now; old links keep working.
        foreach (['exceptions' => 'attendance.exceptions.view', 'corrections' => 'attendance.corrections.view'] as $tab => $permission) {
            Route::get("/{$tab}", fn (Request $request) => redirect()->route('attendance.processing.index', ['tab' => $tab] + $request->query()))
                ->middleware("can:{$permission}")->name("attendance.{$tab}.index");
        }
        // Attendance reports live in the Reports module; old links keep working.
        Route::get('/reports', function (Request $request) {
            $type = array_key_exists((string) $request->query('type'), AttendanceReports::TYPES) ? (string) $request->query('type') : 'daily';

            return redirect()->route("reports.attendance-{$type}", $request->except('type'));
        })->middleware('can:attendance.reports.view')->name('attendance.reports.index');
        Route::get('/settings', Pages\SettingsPage::class)->middleware('can:attendance.settings.view')->name('attendance.settings.index');

        $master = DeviceMaster::key();
        Route::get('/devices', MasterIndex::class)->defaults('master', $master)->middleware('can:attendance.devices.view')->name('attendance.devices.index');
        Route::get('/devices/create', MasterRecord::class)->defaults('master', $master)->middleware('can:attendance.devices.create')->name('attendance.devices.create');
        Route::get('/devices/{record}', MasterRecord::class)->defaults('master', $master)->whereNumber('record')->middleware('can:attendance.devices.view')->name('attendance.devices.show');
    });
