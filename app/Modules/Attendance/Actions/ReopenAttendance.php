<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\Record;
use App\Modules\Attendance\Services\AttendanceProcessingService;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Services\EmployeeAccess;
use App\Support\PeriodLocks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Unlocks a verified record, with a reason, so it can be reprocessed or corrected. The history keeps the verified state. */
class ReopenAttendance
{
    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access, private readonly AttendanceProcessingService $service, private readonly PeriodLocks $locks) {}

    public function execute(User $actor, Record $record, string $reason): void
    {
        $this->access->ensure($actor, 'attendance.verification.unlock', $record->employee);
        abort_unless(Record::query()->visibleTo($actor)->whereKey($record->id)->exists(), 403);
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:500']])->validate();

        $date = $record->date->toDateString();
        $this->locks->ensureOpen($record->employee_id, $date, $date);

        DB::transaction(function () use ($actor, $record, $reason) {
            $locked = Record::query()->lockForUpdate()->findOrFail($record->id);
            if (! $locked->isVerified()) {
                return;
            }
            $locked->forceFill(['review_status' => 'unreviewed', 'verified_by' => null, 'verified_at' => null, 'override_reason' => null])->save();
            $this->service->refreshReview($locked);
            $this->service->revise($locked, 'reopened', $actor->id, $reason);
            $this->audit->record('attendance.record.reopened', $locked, null, ['date' => $locked->date->toDateString(), 'reason' => $reason], $actor, $record->employee->label());
        });
    }
}
