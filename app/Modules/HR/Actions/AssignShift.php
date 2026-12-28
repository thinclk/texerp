<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\ShiftAssignment;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\RosterCollisions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gives one or many employees a default shift from a date. An open-ended earlier assignment is closed the day
 * before; any other overlap is refused. All employees are assigned or none.
 */
class AssignShift
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EmployeeAccess $access,
        private readonly RosterCollisions $collisions,
    ) {}

    /** @param list<int> $employeeIds */
    public function execute(User $actor, array $employeeIds, array $input): int
    {
        $this->access->ensure($actor, 'hr.shift-assignments.create');
        $employeeIds = array_values(array_unique(array_map('intval', $employeeIds)));
        if (count($employeeIds) > 1) {
            $this->access->ensure($actor, 'hr.shift-assignments.bulk');
        }
        $input = array_map(fn ($v) => is_string($v) && trim($v) === '' ? null : $v, $input) + ['employee_ids' => $employeeIds];
        $input['employee_ids'] = $employeeIds;
        $data = Validator::make($input, [
            'employee_ids' => ['required', 'array', 'min:1', 'max:500'],
            'shift_type_id' => ['required', 'integer', Rule::exists('hr_shift_types', 'id')->where('is_active', true)],
            'working_calendar_id' => ['nullable', 'integer', Rule::exists('hr_working_calendars', 'id')->where('is_active', true)],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['employee_ids' => 'employees', 'shift_type_id' => 'shift', 'working_calendar_id' => 'working calendar'])->validate();

        $from = CarbonImmutable::parse($data['effective_from']);
        $to = $data['effective_to'] ?? null;
        $shift = ShiftType::query()->findOrFail($data['shift_type_id']);

        return DB::transaction(function () use ($actor, $data, $from, $to, $shift) {
            $employees = Employee::query()->whereIn('id', $data['employee_ids'])->lockForUpdate()->get();
            if ($employees->count() !== count($data['employee_ids'])) {
                throw ValidationException::withMessages(['employee_ids' => 'An employee no longer exists.']);
            }
            foreach ($employees as $employee) {
                $this->access->ensure($actor, 'hr.shift-assignments.create', $employee);
                $name = $employee->display_name;
                if ($employee->status->isLeaver()) {
                    throw ValidationException::withMessages(['employee_ids' => "{$name} has left the company."]);
                }
                $existing = ShiftAssignment::query()->active()->where('employee_id', $employee->id)->orderBy('effective_from')->get();
                if ($existing->isNotEmpty() && $from->isBefore(today())) {
                    throw ValidationException::withMessages(['effective_from' => "{$name} already has a shift history; a change cannot start in the past."]);
                }
                foreach ($existing as $old) {
                    $overlaps = ($old->effective_to === null || $old->effective_to->toDateString() >= $from->toDateString())
                        && ($to === null || $old->effective_from->toDateString() <= $to);
                    if (! $overlaps) {
                        continue;
                    }
                    if ($old->effective_to !== null || $old->effective_from->toDateString() >= $from->toDateString()) {
                        throw ValidationException::withMessages(['effective_from' => "{$name} already has an assignment in that period. End or cancel it first."]);
                    }
                    $old->update(['effective_to' => $from->subDay()->toDateString(), 'updated_by' => $actor->id]);
                }

                ShiftAssignment::query()->create([
                    'employee_id' => $employee->id, 'shift_type_id' => $shift->id, 'working_calendar_id' => $data['working_calendar_id'] ?? null,
                    'effective_from' => $from->toDateString(), 'effective_to' => $to, 'notes' => $data['notes'] ?? null,
                    'created_by' => $actor->id, 'updated_by' => $actor->id,
                ]);
                $this->collisions->ensure($employee, $from->toDateString());
                $this->audit->record('hr.shift_assignment.created', $employee, null,
                    ['shift' => $shift->name, 'from' => $from->toDateString(), 'to' => $to], $actor, $employee->label());
            }

            return $employees->count();
        });
    }
}
