<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\EmployeeTimeline;
use App\Modules\HR\Support\EmployeeRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Moves a temporary employee's expected confirmation date (later = an extension) with a required reason. */
class ExtendConfirmationPeriod
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EmployeeAccess $access,
        private readonly EmployeeTimeline $timeline,
    ) {}

    /** @param  array{new_date: string, reason: string}  $input */
    public function execute(User $actor, Employee $employee, array $input): Employee
    {
        $this->access->ensure($actor, 'hr.confirmations.extend', $employee);
        $v = Validator::make(EmployeeRules::normalise($input), [
            'new_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ])->validate();

        return DB::transaction(function () use ($actor, $employee, $v) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            if (! $employee->isTemporary()) {
                throw new DomainException('Only a temporary employee has a confirmation period to extend.');
            }
            if ($employee->status->isLeaver()) {
                throw new DomainException('An employee who has left has no confirmation period.');
            }
            $new = CarbonImmutable::parse($v['new_date']);
            if ($new->lt($employee->date_of_joining)) {
                throw ValidationException::withMessages(['new_date' => 'The date cannot be before the joining date.']);
            }
            $old = $employee->expected_confirmation_date;
            if ($old && $old->equalTo($new)) {
                throw new DomainException('That is already the expected confirmation date.');
            }

            $extension = $old === null || $new->gt($old);
            $employee->forceFill([
                'expected_confirmation_date' => $new->toDateString(), 'updated_by' => $actor->id,
                'confirmation_extensions' => $employee->confirmation_extensions + ($extension ? 1 : 0),
            ])->save();

            $this->timeline->record($employee, $extension ? 'confirmation_extended' : 'confirmation_date_adjusted',
                ($extension ? 'Temporary period extended' : 'Expected confirmation date brought forward').' to '.$new->format('j M Y').': '.$v['reason'],
                actor: $actor, details: ['from' => $old?->toDateString(), 'to' => $new->toDateString()]);
            $this->audit->record('hr.employee.confirmation_extended', $employee,
                ['expected_confirmation_date' => $old?->toDateString()], ['expected_confirmation_date' => $new->toDateString(), 'reason' => $v['reason']], $actor, $employee->label());

            return $employee;
        });
    }
}
