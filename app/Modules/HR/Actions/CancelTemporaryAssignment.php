<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\TemporaryAssignment;
use App\Modules\HR\Services\EmployeeAccess;
use Illuminate\Support\Facades\DB;

/** Cancels an upcoming assignment, or ends a current one now. Ended assignments are history and stay untouched. */
class CancelTemporaryAssignment
{
    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access) {}

    public function execute(User $actor, TemporaryAssignment $assignment): TemporaryAssignment
    {
        $this->access->ensure($actor, 'hr.assignments.cancel', $assignment->employee);

        return DB::transaction(function () use ($actor, $assignment) {
            $assignment = TemporaryAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $phase = $assignment->phase();
            if ($phase === 'upcoming') {
                $assignment->status = 'cancelled';
            } elseif ($phase === 'current') {
                $assignment->ends_at = now();
            } else {
                throw new DomainException('This assignment has already ended or been cancelled.');
            }
            $assignment->save();
            $this->audit->record('hr.assignment.'.($phase === 'upcoming' ? 'cancelled' : 'ended_early'), $assignment, null, ['phase_was' => $phase], $actor, $assignment->employee->label());

            return $assignment;
        });
    }
}
