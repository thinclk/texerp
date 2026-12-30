<?php

use App\Modules\Organisation\Services\CompanySettings;
use App\Modules\Payroll\Livewire as Pages;
use App\Modules\Payroll\Models\Slip;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'session.current', 'password.changed', 'locale', AuthenticateSession::class])
    ->prefix('hr/payroll')->group(function () {
        Route::get('/', Pages\Processing::class)->middleware('can:payroll.runs.view')->name('payroll.runs.index');
        Route::get('/runs/{run}', Pages\RunPage::class)->whereNumber('run')->middleware('can:payroll.runs.view')->name('payroll.runs.show');
        Route::get('/slips', Pages\Slips::class)->middleware('can:payroll.slips.view')->name('payroll.slips.index');
        // Printable salary slip: a plain page, so the browser's print function produces the document.
        Route::get('/slips/{slip}', function (int $slip) {
            $record = Slip::query()->visibleTo(auth()->user())->with(['lines', 'employee', 'allocations'])->findOrFail($slip);

            return view('modules.payroll.slip', ['slip' => $record, 'company' => app(CompanySettings::class)->current()]);
        })->whereNumber('slip')->middleware('can:payroll.slips.view')->name('payroll.slips.show');
        Route::get('/structures', Pages\Structures::class)->middleware('can:payroll.structures.view')->name('payroll.structures.index');
        Route::get('/advances', Pages\Loans::class)->middleware('can:payroll.loans.view')->name('payroll.loans.index');
        Route::get('/configuration', Pages\Configuration::class)->middleware('can:payroll.settings.view')->name('payroll.configuration');
    });
