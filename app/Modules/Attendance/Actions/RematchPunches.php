<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\Attendance\Models\Punch;
use App\Modules\Attendance\Services\AttendanceAccess;
use App\Modules\Attendance\Services\DeviceMappings;
use App\Modules\Attendance\Services\PunchIngestor;
use App\Modules\Core\Services\AuditLogger;

/** Matches unmatched check-ins again, after identifiers have been mapped. Only the employee link and status change. */
class RematchPunches
{
    public function __construct(private readonly AuditLogger $audit, private readonly AttendanceAccess $access, private readonly DeviceMappings $mappings) {}

    public function execute(User $actor): int
    {
        $this->access->ensureUnmatched($actor);
        $this->mappings->forget();
        $matched = 0;
        $keys = [];
        Punch::query()->where('status', 'unmatched')->whereNotNull('occurred_at')->chunkById(500, function ($punches) use (&$matched, &$keys) {
            foreach ($punches as $punch) {
                $date = $punch->occurred_at->toDateString();
                $key = PunchIngestor::unknownKey($punch->attendance_device_id, $punch->external_identifier, $date);
                $employee = $this->mappings->employeeFor($punch->external_identifier, $punch->attendance_device_id, $date);
                if ($employee) {
                    $punch->update(['employee_id' => $employee, 'status' => 'matched', 'status_reason' => null]);
                    $matched++;
                    $keys[$key] = true;
                }
            }
        });
        foreach (array_chunk(array_keys($keys), 500) as $chunk) {
            AttendanceException::query()->whereIn('dedupe_key', $chunk)->whereIn('status', AttendanceException::UNRESOLVED)
                ->update(['status' => 'resolved', 'note' => 'Identifier mapped and check-ins matched.', 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
        }
        $matched && $this->audit->record('attendance.checkins.rematched', null, null, ['matched' => $matched], $actor, 'Attendance check-ins');

        return $matched;
    }
}
