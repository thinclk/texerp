<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\RosterEntry;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\RosterCollisions;
use App\Modules\HR\Services\ScheduleResolver;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Rosters a shift or a rest day for employees on dates (today or later). One date for one person is a shift
 * override (hr.roster.override); anything larger is scheduling (hr.roster.schedule). Working on a weekly off or
 * holiday needs hr.roster.holiday-work; replacing an entry needs hr.roster.cancel. All or nothing.
 */
class ScheduleShifts
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EmployeeAccess $access,
        private readonly ScheduleResolver $resolver,
        private readonly RosterCollisions $collisions,
    ) {}

    /**
     * @param  list<int>  $employeeIds
     * @param  list<string>  $dates
     * @return int number of entries written
     */
    public function execute(User $actor, array $employeeIds, array $dates, array $input): int
    {
        $employeeIds = array_values(array_unique(array_map('intval', $employeeIds)));
        $dates = array_values(array_unique($dates));
        sort($dates);
        $single = count($employeeIds) === 1 && count($dates) === 1;
        if (! ($actor->can('hr.roster.schedule') || ($single && $actor->can('hr.roster.override')))) {
            throw new AuthorizationException('You do not have permission to do that.');
        }

        $input = array_map(fn ($v) => is_string($v) && trim($v) === '' ? null : $v, $input);
        $data = Validator::make($input + ['employee_ids' => $employeeIds, 'dates' => $dates], [
            'employee_ids' => ['required', 'array', 'min:1', 'max:200'],
            'dates' => ['required', 'array', 'min:1', 'max:62'],
            'dates.*' => ['date_format:Y-m-d', 'after_or_equal:today'],
            'kind' => ['required', Rule::in(['shift', 'rest'])],
            'shift_type_id' => ['nullable', 'required_if:kind,shift', 'integer', Rule::exists('hr_shift_types', 'id')->where('is_active', true)],
            'reason' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['dates.*.after_or_equal' => 'Past schedules cannot be changed.', 'dates.required' => 'Choose at least one date.'],
            ['employee_ids' => 'employees', 'shift_type_id' => 'shift'])->validate();

        $shiftId = $data['kind'] === 'shift' ? (int) $data['shift_type_id'] : null;
        $shiftName = $shiftId ? ShiftType::query()->findOrFail($shiftId)->name : 'Rest day';

        return DB::transaction(function () use ($actor, $data, $shiftId, $shiftName) {
            $employees = Employee::query()->whereIn('id', $data['employee_ids'])->lockForUpdate()->get();
            if ($employees->count() !== count($data['employee_ids'])) {
                throw ValidationException::withMessages(['employee_ids' => 'An employee no longer exists.']);
            }
            $written = 0;
            foreach ($employees as $employee) {
                if (! $this->access->inScope($actor, $employee)) {
                    throw new AuthorizationException('That employee is outside your access scope.');
                }
                $changed = [];
                foreach ($data['dates'] as $date) {
                    $current = $this->resolver->resolve($employee, $date);
                    if ($current->status === 'not_employed') {
                        throw ValidationException::withMessages(['dates' => "{$employee->display_name} is not employed on ".CarbonImmutable::parse($date)->format('j M Y').'.']);
                    }
                    $existing = RosterEntry::query()->active()->where('employee_id', $employee->id)->whereDate('date', $date)->first();
                    if ($existing && $existing->kind === $data['kind'] && $existing->shift_type_id == $shiftId) {
                        continue;
                    }
                    $holidayWork = $shiftId !== null && $current->holidayType !== null;
                    if ($holidayWork && ! $actor->can('hr.roster.holiday-work')) {
                        throw new AuthorizationException('Scheduling work on a weekly off or holiday needs the holiday-work permission.');
                    }
                    if ($existing) {
                        $this->access->ensure($actor, 'hr.roster.cancel');
                        $existing->update(['status' => 'superseded', 'active_date' => null, 'closed_by' => $actor->id, 'closed_at' => now()]);
                    }
                    RosterEntry::query()->create([
                        'employee_id' => $employee->id, 'date' => $date, 'active_date' => $date, 'kind' => $data['kind'], 'shift_type_id' => $shiftId,
                        'is_holiday_work' => $holidayWork, 'reason' => $data['reason'], 'notes' => $data['notes'] ?? null, 'created_by' => $actor->id,
                    ]);
                    $changed[] = $date;
                }
                foreach ($changed as $date) {
                    $this->collisions->ensure($employee, $date);
                }
                if ($changed !== []) {
                    $this->audit->record('hr.roster.scheduled', $employee, null,
                        ['schedule' => $shiftName, 'dates' => $changed, 'reason' => $data['reason']], $actor, $employee->label());
                }
                $written += count($changed);
            }

            return $written;
        });
    }
}
