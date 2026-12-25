<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\ProcessingRun;
use App\Modules\Attendance\Services\AttendanceProcessingService;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Processes (or simulates) a date range for the employees the actor may see, narrowed by the given filters. */
class ProcessAttendance
{
    public const MAX_DAYS = 62;

    public function __construct(
        private readonly EmployeeAccess $access,
        private readonly AttendanceProcessingService $service,
        private readonly AuditLogger $audit,
    ) {}

    /** @param  array{from: string, to: string, division_id?: mixed, department_id?: mixed, employee_ids?: list<mixed>}  $input */
    public function execute(User $actor, array $input, bool $simulate = false): array
    {
        $this->access->ensure($actor, 'attendance.records.process');
        $v = Validator::make($input, [
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from', 'before_or_equal:today'],
            'division_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'employee_ids' => ['nullable', 'array'], 'employee_ids.*' => ['integer'],
        ])->validate();
        $from = CarbonImmutable::parse($v['from'])->toDateString();
        $to = CarbonImmutable::parse($v['to'])->toDateString();
        if (CarbonImmutable::parse($from)->diffInDays($to) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'Process at most '.self::MAX_DAYS.' days at a time.']);
        }

        $employees = Employee::query()->visibleTo($actor)
            ->where('date_of_joining', '<=', $to)
            ->where(fn ($q) => $q->whereNull('last_working_date')->orWhere('last_working_date', '>=', $from))
            ->when($v['division_id'] ?? null, fn ($q, $id) => $q->where('hr_employees.division_id', $id))
            ->when($v['department_id'] ?? null, fn ($q, $id) => $q->where('hr_employees.department_id', $id))
            ->when($v['employee_ids'] ?? null, fn ($q, $ids) => $q->whereIn('hr_employees.id', $ids))
            ->orderBy('display_name')->get();

        (int) ini_get('max_execution_time') > 0 && @set_time_limit(300); // never impose a limit on CLI runs
        $result = $this->service->process($employees, $from, $to, $actor->id, $simulate);
        $result['employees'] = $employees->count();

        if (! $simulate) {
            $run = ProcessingRun::query()->create([
                'from_date' => $from, 'to_date' => $to, 'filters' => array_filter(array_diff_key($v, ['from' => 1, 'to' => 1])),
                'counts' => $result['counts'] + ['employees' => $employees->count()], 'errors' => $result['errors'], 'created_by' => $actor->id,
            ]);
            $this->audit->record('attendance.records.processed', $run, null, ['from' => $from, 'to' => $to] + $result['counts'], $actor, "Attendance {$from} to {$to}");
        }

        return $result;
    }
}
