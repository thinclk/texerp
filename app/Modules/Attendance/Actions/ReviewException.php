<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\Attendance\Services\AttendanceAccess;
use App\Modules\Attendance\Services\AttendanceProcessingService;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Services\EmployeeAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** A human decision about an exception. It never changes check-ins or attendance figures. */
class ReviewException
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EmployeeAccess $employees,
        private readonly AttendanceAccess $access,
        private readonly AttendanceProcessingService $service,
    ) {}

    public function execute(User $actor, AttendanceException $exception, array $input): void
    {
        $this->employees->ensure($actor, 'attendance.exceptions.review', $exception->employee);
        $exception->employee_id || $this->access->ensureUnmatched($actor);
        $v = Validator::make($input, [
            'status' => ['required', Rule::in(array_keys(AttendanceException::STATUSES))],
            'note' => ['nullable', 'string', 'max:500', Rule::requiredIf(in_array($input['status'] ?? '', ['resolved', 'dismissed'], true))],
        ], [], ['note' => 'reason'])->validate();

        DB::transaction(function () use ($actor, $exception, $v) {
            $old = $exception->status;
            $exception->update(['status' => $v['status'], 'note' => $v['note'] ?? null, 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
            if ($record = $exception->record) {
                $this->service->refreshReview($record);
            }
            $this->audit->record('attendance.exception.reviewed', $exception, ['status' => $old], ['status' => $v['status'], 'note' => $v['note'] ?? null], $actor, AttendanceException::TYPES[$exception->type].' '.$exception->date->toDateString());
        });
    }
}
