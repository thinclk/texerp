<?php

use App\Modules\Leave\Actions\SaveLeaveRequest;
use App\Modules\Leave\Livewire as Pages;
use App\Modules\Leave\Masters\LeaveTypeMaster;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Organisation\Livewire\MasterIndex;
use App\Modules\Organisation\Livewire\MasterRecord;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::middleware(['auth', 'active', 'session.current', 'password.changed', 'locale', AuthenticateSession::class])
    ->prefix('hr/leave')->group(function () {
        Route::get('/', Pages\Management::class)->middleware('can:leave.requests.access')->name('leave.requests.index');
        Route::get('/balances', Pages\Balances::class)->middleware('can:leave.balances.view')->name('leave.balances.index');
        Route::get('/configuration', Pages\Configuration::class)->middleware('can:leave.settings.view')->name('leave.configuration');
        // Supporting documents are private: only someone who may see the request can download it.
        Route::get('/documents/{request}', function (int $request) {
            $leave = LeaveRequest::query()->visibleTo(auth()->user())->findOrFail($request);
            abort_unless($leave->document_path && Storage::disk(SaveLeaveRequest::DISK)->exists($leave->document_path), 404);

            return Storage::disk(SaveLeaveRequest::DISK)->download($leave->document_path, $leave->document_name);
        })->whereNumber('request')->middleware('can:leave.requests.access')->name('leave.documents.show');

        $master = LeaveTypeMaster::key();
        Route::get('/types', MasterIndex::class)->defaults('master', $master)->middleware('can:leave.types.view')->name('leave.leave-types.index');
        Route::get('/types/create', MasterRecord::class)->defaults('master', $master)->middleware('can:leave.types.create')->name('leave.leave-types.create');
        Route::get('/types/{record}', MasterRecord::class)->defaults('master', $master)->whereNumber('record')->middleware('can:leave.types.view')->name('leave.leave-types.show');
    });
