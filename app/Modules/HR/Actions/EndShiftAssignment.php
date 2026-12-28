<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\ShiftAssignment;
use App\Modules\HR\Services\EmployeeAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cancels an assignment that has not started (the assignment it had replaced takes over again), or ends a
 * running one today. Days already past are never changed.
 */
class EndShiftAssignment
{
    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access) {}

    public function execute(User $actor, ShiftAssignment $assignment): void
    {
        $employee = $assignment->employee;
        $this->access->ensure($actor, 'hr.shift-assignments.update', $employee);

        DB::transaction(function () use ($actor, $assignment, $employee) {
            $assignment = ShiftAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $phase = $assignment->phase();
            if ($phase === 'upcoming') {
                $previous = ShiftAssignment::query()->active()->where('employee_id', $assignment->employee_id)
                    ->whereDate('effective_to', CarbonImmutable::parse($assignment->effective_from->toDateString())->subDay())->first();
                $assignment->update(['status' => 'cancelled', 'updated_by' => $actor->id]);
                $previous?->update(['effective_to' => $assignment->effective_to?->toDateString(), 'updated_by' => $actor->id]);
            } elseif ($phase === 'current') {
                $assignment->update(['effective_to' => today()->toDateString(), 'updated_by' => $actor->id]);
            } else {
                throw new DomainException('This assignment has already ended.');
            }
            $this->audit->record('hr.shift_assignment.'.($phase === 'upcoming' ? 'cancelled' : 'ended'), $employee, null,
                ['shift' => $assignment->shiftType->name, 'from' => $assignment->effective_from->toDateString(), 'to' => $assignment->effective_to?->toDateString()], $actor, $employee->label());
        });
    }
}
