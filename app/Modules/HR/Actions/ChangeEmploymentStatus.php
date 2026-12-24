<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\EmployeeTimeline;
use App\Modules\HR\Support\EmployeeRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Changes employment status. Records are retained when employment ends. Never touches the linked user account:
 * deactivating the login is a separate, explicit action (DeactivateEmployeeUser).
 */
class ChangeEmploymentStatus
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EmployeeAccess $access,
        private readonly EmployeeTimeline $timeline,
    ) {}

    /** @param  array{status: string, effective_date?: ?string, resignation_date?: ?string, last_working_date?: ?string, reason?: ?string}  $input */
    public function execute(User $actor, Employee $employee, array $input): Employee
    {
        $this->access->ensure($actor, 'hr.employees.manage-status', $employee);
        $v = Validator::make(EmployeeRules::normalise($input), [
            'status' => ['required', Rule::enum(EmploymentStatus::class)],
            'effective_date' => ['nullable', 'date'],
            'resignation_date' => ['nullable', 'date'],
            'last_working_date' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ])->validate();
        $status = EmploymentStatus::from($v['status']);

        return DB::transaction(function () use ($actor, $employee, $v, $status) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $previous = $employee->status;
            if ($previous === $status) {
                return $employee;
            }
            $effective = isset($v['effective_date']) ? CarbonImmutable::parse($v['effective_date']) : today();

            if ($status->isLeaver()) {
                $last = $v['last_working_date'] ?? $employee->last_working_date?->toDateString();
                $resigned = $v['resignation_date'] ?? $employee->resignation_date?->toDateString();
                foreach (['last_working_date' => $last, 'resignation_date' => $resigned] as $field => $date) {
                    if ($date && CarbonImmutable::parse($date)->lt($employee->date_of_joining)) {
                        throw ValidationException::withMessages([$field => 'This date cannot be before the joining date.']);
                    }
                }
                $employee->forceFill(['resignation_date' => $resigned, 'last_working_date' => $last, 'leaving_reason' => $v['reason'] ?? $employee->leaving_reason]);
            } elseif ($previous->isLeaver()) {
                // Returning to work: the departure details no longer describe the current state (history keeps the event).
                $employee->forceFill(['resignation_date' => null, 'last_working_date' => null, 'leaving_reason' => null]);
            }
            $employee->forceFill(['status' => $status, 'updated_by' => $actor->id])->save();

            $this->timeline->record($employee, 'status_changed', "Status changed from {$previous->label()} to {$status->label()}".(($v['reason'] ?? null) ? ': '.$v['reason'] : ''), $effective, actor: $actor);
            $this->audit->record('hr.employee.status_changed', $employee, ['status' => $previous], ['status' => $status, 'reason' => $v['reason'] ?? null], $actor, $employee->label());

            return $employee;
        });
    }
}
