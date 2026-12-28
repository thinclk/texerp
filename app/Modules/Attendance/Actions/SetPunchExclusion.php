<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\Punch;
use App\Modules\Attendance\Services\AttendanceAccess;
use App\Modules\Attendance\Services\DeviceMappings;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Services\EmployeeAccess;
use Illuminate\Support\Facades\Validator;

/** Excludes a check-in from processing (with a reason) or restores it. The event itself is never changed or removed. */
class SetPunchExclusion
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EmployeeAccess $employees,
        private readonly AttendanceAccess $access,
        private readonly DeviceMappings $mappings,
    ) {}

    public function execute(User $actor, Punch $punch, bool $exclude, ?string $reason = null): void
    {
        $this->employees->ensure($actor, 'attendance.checkins.exclude', $punch->employee);
        $punch->employee_id || $this->access->ensureUnmatched($actor);

        if ($exclude) {
            Validator::make(['reason' => trim((string) $reason)], ['reason' => ['required', 'string', 'max:500']])->validate();
            if ($punch->status === 'excluded') {
                return;
            }
            $punch->update(['status' => 'excluded', 'excluded_by' => $actor->id, 'excluded_at' => now(), 'exclusion_reason' => trim($reason)]);
        } else {
            if ($punch->status !== 'excluded') {
                return;
            }
            $status = match (true) {
                $punch->occurred_at === null => 'invalid',
                $punch->employee_id !== null => 'matched',
                default => 'unmatched',
            };
            $punch->update(['status' => $status, 'excluded_by' => null, 'excluded_at' => null, 'exclusion_reason' => null]);
        }
        $this->audit->record('attendance.checkin.'.($exclude ? 'excluded' : 'restored'), $punch, null, $exclude ? ['reason' => trim($reason)] : [], $actor, $punch->employee?->label() ?? "Check-in {$punch->id}");
    }
}
