<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\Attendance\Models\Record;
use App\Modules\Attendance\Services\AttendanceProcessingService;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Services\EmployeeAccess;
use Illuminate\Support\Facades\DB;

/** Verifies and locks records. Pending records and open critical exceptions need an authorised, recorded override. */
class VerifyAttendance
{
    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access, private readonly AttendanceProcessingService $service) {}

    /**
     * @param  list<int|string>  $ids
     * @return array{verified: int, blocked: list<string>}
     */
    public function execute(User $actor, array $ids, ?string $overrideReason = null): array
    {
        $this->access->ensure($actor, 'attendance.verification.verify');
        $overrideReason = trim((string) $overrideReason) ?: null;
        $overrideReason && $this->access->ensure($actor, 'attendance.verification.override');

        $verified = 0;
        $blocked = [];
        foreach (Record::query()->visibleTo($actor)->whereIn('id', array_map('intval', $ids))->with('employee')->get() as $record) {
            $done = DB::transaction(function () use ($actor, $record, $overrideReason) {
                $locked = Record::query()->lockForUpdate()->findOrFail($record->id);
                if ($locked->isVerified()) {
                    return false;
                }
                $critical = $locked->exceptions()->where('severity', 'critical')->whereIn('status', AttendanceException::UNRESOLVED)->exists();
                $blocked = $critical || $locked->processing_status !== 'processed' || $locked->classification === 'pending';
                if ($blocked && ! $overrideReason) {
                    return null;
                }
                $locked->forceFill([
                    'review_status' => 'verified', 'verified_by' => $actor->id, 'verified_at' => now(),
                    'override_reason' => $blocked ? mb_substr($overrideReason, 0, 500) : null,
                ])->save();
                $this->service->revise($locked, 'verified', $actor->id, $locked->override_reason);
                $this->audit->record('attendance.record.verified', $locked, null, ['date' => $locked->date->toDateString(), 'override' => $locked->override_reason], $actor, $record->employee->label());

                return true;
            });
            if ($done) {
                $verified++;
            } elseif ($done === null) {
                $blocked[] = $record->employee->employee_code.' '.$record->date->format('j M');
            }
        }

        return ['verified' => $verified, 'blocked' => $blocked];
    }
}
