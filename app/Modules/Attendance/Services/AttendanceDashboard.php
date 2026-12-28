<?php

namespace App\Modules\Attendance\Services;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\Attendance\Models\Import;
use App\Modules\Attendance\Models\Punch;
use App\Modules\Attendance\Models\Record;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\ScheduleResolver;
use Carbon\CarbonImmutable;

/** Figures of one date, limited to the viewer's scope. Metrics overlap (a late employee is usually also present). */
class AttendanceDashboard
{
    public function __construct(private readonly ScheduleResolver $schedules, private readonly AttendanceAccess $access) {}

    public function figures(User $user, string $date, ?int $divisionId = null, ?int $departmentId = null): array
    {
        $day = CarbonImmutable::parse($date);
        $employees = Employee::query()->visibleTo($user)
            ->when($divisionId, fn ($q) => $q->where('hr_employees.division_id', $divisionId))
            ->when($departmentId, fn ($q) => $q->where('hr_employees.department_id', $departmentId))
            ->where('date_of_joining', '<=', $day->toDateString())
            ->where(fn ($q) => $q->whereNull('last_working_date')->orWhere('last_working_date', '>=', $day->toDateString()))
            ->get();
        $ids = $employees->pluck('id');

        $expected = 0;
        foreach ($employees->chunk(200) as $chunk) {
            foreach ($this->schedules->resolveRange($chunk, $day->toDateString(), $day->toDateString()) as $days) {
                $expected += $days[$day->toDateString()]->isScheduled() ? 1 : 0;
            }
        }
        $records = Record::query()->visibleTo($user)->whereIn('employee_id', $ids)->whereDate('date', $day)
            ->get(['classification', 'review_status', 'is_late', 'is_early', 'exception_codes', 'holiday_type', 'worked_minutes', 'first_in']);
        $class = fn (string $c) => $records->where('classification', $c)->count();

        return [
            'expected' => $expected,
            'with_checkins' => Punch::query()->usable()->whereIn('employee_id', $ids)
                ->where('occurred_at', '>=', $day->startOfDay())->where('occurred_at', '<', $day->addDay()->startOfDay())->distinct()->count('employee_id'),
            'processed' => $records->count(),
            'present' => $class('present'),
            'absent' => $class('absent'),
            'pending' => $class('pending'),
            'late' => $records->where('is_late', true)->count(),
            'early' => $records->where('is_early', true)->count(),
            'missing' => $records->filter(fn ($r) => array_intersect($r->exception_codes, ['missing_in', 'missing_out', 'no_punches']))->count(),
            'holiday' => $records->filter(fn ($r) => $r->holiday_type !== null && $r->first_in !== null)->count(),
            'unverified' => $records->where('review_status', '!=', 'verified')->count(),
            'open_exceptions' => AttendanceException::query()->visibleTo($user)->whereIn('status', AttendanceException::UNRESOLVED)
                ->whereDate('date', $day)->where(fn ($q) => $q->whereIn('employee_id', $ids)->orWhereNull('employee_id'))->count(),
            'unmatched' => $this->access->seesUnmatched($user) ? Punch::query()->whereIn('status', ['unmatched', 'invalid'])->count() : null,
            'last_import' => $user->can('attendance.checkins.view') ? Import::query()->where('status', 'completed')->latest('id')->value('created_at') : null,
        ];
    }
}
