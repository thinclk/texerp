<?php

use App\Modules\HR\Http\Controllers\DocumentDownloadController;
use App\Modules\HR\Http\Controllers\EmployeePhotoController;
use App\Modules\HR\Http\Controllers\HrDashboardController;
use App\Modules\HR\Livewire\Assignments;
use App\Modules\HR\Livewire\Confirmations;
use App\Modules\HR\Livewire\Documents;
use App\Modules\HR\Livewire\Employees\Import as EmployeeImport;
use App\Modules\HR\Livewire\Employees\Index as EmployeeIndex;
use App\Modules\HR\Livewire\Employees\Show as EmployeeShow;
use App\Modules\HR\Livewire\NumberingSeriesPage;
use App\Modules\HR\Livewire\Scheduling\Roster;
use App\Modules\HR\Livewire\Scheduling\ShiftAssignments;
use App\Modules\HR\Livewire\SettingsPage;
use App\Modules\HR\Livewire\Transfers;
use App\Modules\Organisation\Livewire\MasterIndex;
use App\Modules\Organisation\Livewire\MasterRecord;
use App\Modules\Organisation\Masters\Masters;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'session.current', 'password.changed', 'locale', AuthenticateSession::class])
    ->prefix('hr')->group(function () {
        Route::get('/', HrDashboardController::class)->middleware('can:hr.dashboard.view')->name('hr.dashboard');

        Route::get('/employees', EmployeeIndex::class)->middleware('can:hr.employees.view')->name('hr.employees.index');
        Route::get('/employees/create', EmployeeShow::class)->middleware('can:hr.employees.create')->name('hr.employees.create');
        Route::get('/employees/import', EmployeeImport::class)->middleware('can:hr.employees.enter-existing')->name('hr.employees.import');
        Route::get('/employees/{employee}', EmployeeShow::class)->whereNumber('employee')->middleware('can:hr.employees.view')->name('hr.employees.show');
        Route::get('/employees/{employee}/photo', EmployeePhotoController::class)->whereNumber('employee')->middleware('can:hr.personal.view')->name('hr.employees.photo');

        Route::get('/confirmations', Confirmations::class)->middleware('can:hr.confirmations.view')->name('hr.confirmations.index');
        Route::get('/transfers', Transfers::class)->middleware('can:hr.transfers.view')->name('hr.transfers.index');
        Route::get('/assignments', Assignments::class)->middleware('can:hr.assignments.view')->name('hr.assignments.index');
        Route::get('/documents', Documents::class)->middleware('can:hr.documents.view')->name('hr.documents.index');
        Route::get('/documents/{document}/download', DocumentDownloadController::class)->whereNumber('document')->middleware('can:hr.documents.view')->name('hr.documents.download');

        Route::get('/shift-assignments', ShiftAssignments::class)->middleware('can:hr.shift-assignments.view')->name('hr.shift-assignments.index');
        Route::get('/roster', Roster::class)->middleware('can:hr.roster.view')->name('hr.roster.index');

        Route::prefix('configuration')->group(function () {
            foreach (Masters::all() as $key => $master) {
                if ($master::routePrefix() !== 'hr') {
                    continue;
                }
                $permission = $master::permission();
                Route::get("/{$key}", MasterIndex::class)->defaults('master', $key)->middleware("can:{$permission}.view")->name("hr.{$key}.index");
                Route::get("/{$key}/create", MasterRecord::class)->defaults('master', $key)->middleware("can:{$permission}.create")->name("hr.{$key}.create");
                Route::get("/{$key}/{record}", MasterRecord::class)->defaults('master', $key)->whereNumber('record')->middleware("can:{$permission}.view")->name("hr.{$key}.show");
            }
            Route::get('/numbering', NumberingSeriesPage::class)->middleware('can:hr.numbering.view')->name('hr.numbering.index');
            Route::get('/settings', SettingsPage::class)->middleware('can:hr.settings.view')->name('hr.settings.index');
        });
    });
