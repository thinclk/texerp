<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\RosterEntry;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\ScheduleResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Copies the rostered entries of a period into a later one. Default shifts carry over by themselves. A shift
 * that would newly fall on a weekly off or holiday is skipped: holiday work is only ever scheduled deliberately.
 */
class CopySchedule
{
    public function __construct(
        private readonly EmployeeAccess $access,
        private readonly ScheduleResolver $resolver,
        private readonly ScheduleShifts $schedule,
    ) {}

    /**
     * @param  list<int>  $employeeIds
     * @return array{copied: int, skipped: int}
     */
    public function execute(User $actor, array $employeeIds, array $input): array
    {
        $this->access->ensure($actor, 'hr.roster.schedule');
        $data = Validator::make($input, [
            'source_from' => ['required', 'date_format:Y-m-d'],
            'source_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:source_from'],
            'target_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'after:source_to'],
        ], ['target_from.after' => 'The new period must start after the period being copied.'])->validate();

        $from = CarbonImmutable::parse($data['source_from']);
        $offset = (int) $from->diffInDays(CarbonImmutable::parse($data['target_from']));
        if ($from->diffInDays(CarbonImmutable::parse($data['source_to'])) > 30) {
            throw ValidationException::withMessages(['source_to' => 'Copy at most 31 days at a time.']);
        }
        $entries = RosterEntry::query()->active()->whereIn('employee_id', array_map('intval', $employeeIds))
            ->whereBetween('date', [$data['source_from'], $data['source_to']])->orderBy('date')->get();
        if ($entries->isEmpty()) {
            throw ValidationException::withMessages(['source_from' => 'Nothing is rostered for these employees in that period.']);
        }
        $employees = Employee::query()->whereIn('id', $entries->pluck('employee_id'))->get()->keyBy('id');

        return DB::transaction(function () use ($actor, $entries, $employees, $offset) {
            $result = ['copied' => 0, 'skipped' => 0];
            foreach ($entries as $entry) {
                $date = CarbonImmutable::parse($entry->date->toDateString())->addDays($offset)->toDateString();
                $employee = $employees[$entry->employee_id];
                if ($entry->kind === 'shift' && ! $entry->is_holiday_work && $this->resolver->resolve($employee, $date)->holidayType !== null) {
                    $result['skipped']++;

                    continue;
                }
                $result['copied'] += $this->schedule->execute($actor, [$employee->id], [$date], [
                    'kind' => $entry->kind, 'shift_type_id' => $entry->shift_type_id, 'reason' => 'Copied: '.$entry->reason,
                ]);
            }

            return $result;
        });
    }
}
