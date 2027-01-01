<?php

namespace App\Modules\Attendance\Services;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\Attendance\Models\Correction;
use App\Modules\Attendance\Models\Punch;
use App\Modules\Attendance\Models\Record;
use App\Modules\Attendance\Support\LeaveSource;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\ShiftAssignment;
use App\Modules\HR\Models\WorkingTimeRule;
use App\Modules\HR\Services\ScheduleResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Attendance figures contributed to the HR overview and the Shifts & Attendance workspace. Every query is
 * limited to the viewer's scope and every figure needs its own permission.
 *
 * One definition is used by the cards, the status chart and the trend. For one day, each employee counts once:
 *  - PRESENT: a recorded IN or OUT (today also a check-in not processed yet), or classified as attended;
 *  - ON LEAVE: approved leave and no attendance;
 *  - ABSENT: only when processing has classified the day absent (shift closed, source data confirmed complete);
 *  - NOT YET KNOWN: scheduled but none of the above. It is never counted as absence.
 */
class AttendanceWorkspaceMetrics
{
    private const DAYS = 14;

    private const ATTENDED = ['present', 'half_day', 'holiday_worked', 'unscheduled_work'];

    private const MISSING = ['missing_in', 'missing_out', 'no_punches'];

    private const OVERTIME = ['ot_before_minutes', 'ot_after_minutes', 'ot_holiday_minutes', 'ot_other_minutes'];

    public function __construct(private readonly ScheduleResolver $schedules, private readonly LeaveSource $leave) {}

    /** Present and absent today, for the HR overview. @return list<array<string, mixed>> */
    public function summary(User $user): array
    {
        if (! $user->can('attendance.dashboard.view')) {
            return [];
        }
        $day = $this->day($user);

        return [
            ['label' => 'Present today', 'value' => $day['present']->count(), 'route' => 'attendance.dashboard'],
            ['label' => 'Absent today', 'value' => $day['absent']->count(), 'route' => 'attendance.dashboard', 'hint' => 'Confirmed absences only'],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function today(User $user): array
    {
        if (! $user->can('attendance.dashboard.view')) {
            return [];
        }
        $day = $this->day($user);
        $route = $user->can('attendance.records.view') ? 'attendance.records.index' : 'attendance.dashboard';
        $present = $day['present']->count();
        $decided = $present + $day['absent']->count();
        $card = fn (string $label, int|string $value, ?string $hint = null) => ['label' => $label, 'value' => $value, 'route' => $route, 'hint' => $hint];

        return [
            $card('Present', $present, 'Today'),
            $card('Absent', $day['absent']->count(), 'Confirmed only'),
            $card('On leave', $day['onLeave']->count(), 'Approved, no check-in'),
            $card('Late arrivals', $day['records']->where('is_late', true)->count(), 'From processed attendance'),
            $card('Missing punches', $day['records']->filter(fn (Record $r) => array_intersect($r->exception_codes, self::MISSING))->count(), 'Incomplete, not absent'),
            $card('Attendance rate', $decided ? round($present / $decided * 100).'%' : '—', 'Present ÷ (present + absent)'),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function charts(User $user): array
    {
        $attention = $this->attention($user);
        if (! $user->can('attendance.dashboard.view')) {
            return $attention;
        }
        $day = $this->day($user);
        $to = CarbonImmutable::today();
        $from = $to->subDays(self::DAYS - 1);
        $byDay = Record::query()->visibleTo($user)->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->get(['employee_id', 'date', 'classification', 'first_in', 'last_out', 'is_late', ...self::OVERTIME])->groupBy(fn (Record $r) => $r->date->toDateString());

        $trend = [];
        for ($d = $from; $d <= $to; $d = $d->addDay()) {
            $records = $byDay->get($d->toDateString(), collect());
            $present = $d->isSameDay($to) ? $day['present'] : $records->filter($this->attended(...))->pluck('employee_id');
            $trend[] = ['label' => $d->format('j M'), 'values' => [
                $present->count(),
                $records->where('is_late', true)->count(),
                $records->filter(fn (Record $r) => collect(self::OVERTIME)->sum(fn ($c) => $r->{$c}) > 0)->count(),
            ]];
        }

        return [
            ['type' => 'donut', 'title' => 'Attendance status today', 'empty' => 'Nobody is scheduled or recorded today.', 'items' => [
                ['label' => 'Present', 'value' => $day['present']->count(), 'tone' => 'success'],
                ['label' => 'On leave', 'value' => $day['onLeave']->count(), 'tone' => 'brand'],
                ['label' => 'Absent', 'value' => $day['absent']->count(), 'tone' => 'danger'],
                ['label' => 'Not yet known', 'value' => $day['unknown']->count(), 'tone' => 'context'],
            ]],
            ['type' => 'donut', 'title' => 'Shift distribution today', 'empty' => 'Nobody is scheduled today.',
                'items' => $day['shifts']->map(fn (int $n, string $name) => ['label' => $name, 'value' => $n])->values()->all()],
            ['type' => 'line', 'title' => 'Attendance trend, last '.self::DAYS.' days', 'points' => $trend, 'empty' => 'No attendance processed in this period.',
                'series' => [['name' => 'Present', 'tone' => 'series-1'], ['name' => 'Late', 'tone' => 'series-2'], ['name' => 'With overtime', 'tone' => 'series-3']]],
            ...$attention,
        ];
    }

    /** Attendance set-up that payroll depends on. @return list<array<string, mixed>> */
    public function readiness(User $user): array
    {
        $items = [];
        if ($user->can('hr.working-time-rules.view')) {
            $undecided = WorkingTimeRule::query()->where('is_active', true)->whereNull('full_day_minutes')->whereNull('half_day_minutes')->whereNull('absent_below_minutes')->count();
            $items[] = ['label' => 'Attendance thresholds (full day, half day, absent)', 'route' => 'hr.working-time-rules.index',
                'value' => $undecided ? "{$undecided} rule(s) undecided" : 'Ready', 'tone' => $undecided ? 'warning' : 'success'];
        }
        if ($user->can('attendance.settings.view')) {
            $through = app(AttendanceSettings::class)->dataCompleteThrough();
            $items[] = ['label' => 'Source data confirmed complete through', 'route' => 'attendance.settings.index',
                'value' => $through ? CarbonImmutable::parse($through)->format('j M Y') : 'Never', 'tone' => $through ? 'success' : 'warning'];
        }

        return $items ? [['type' => 'list', 'title' => 'Setup readiness', 'items' => $items]] : [];
    }

    /** Work waiting for someone, across all dates. @return list<array<string, mixed>> */
    private function attention(User $user): array
    {
        $items = [];
        $item = function (string $label, int $count, string $route, ?string $hint = null) use (&$items) {
            $items[] = ['label' => $label, 'value' => $count, 'route' => $route, 'tone' => $count ? 'warning' : 'success', 'hint' => $hint];
        };
        if ($user->can('attendance.exceptions.view')) {
            $open = fn () => AttendanceException::query()->visibleTo($user)->whereIn('status', AttendanceException::UNRESOLVED);
            $item('Missing punches', $open()->whereIn('type', self::MISSING)->count(), 'attendance.exceptions.index', 'Incomplete attendance, not absence');
            $item('Unresolved exceptions', $open()->count(), 'attendance.exceptions.index');
        }
        if ($user->can('attendance.corrections.view')) {
            $item('Pending corrections', Correction::query()->visibleTo($user)->where('status', 'submitted')->count(), 'attendance.corrections.index');
        }
        if ($user->can('attendance.records.view')) {
            $item('Pending verification', Record::query()->visibleTo($user)->where('review_status', '!=', 'verified')->whereDate('date', '<', today())->count(),
                'attendance.records.index', 'Days before today');
        }
        if ($user->can('hr.shift-assignments.view')) {
            $today = today()->toDateString();
            $item('Unassigned shifts', Employee::query()->visibleTo($user)->where('status', EmploymentStatus::Active->value)
                ->whereNotIn('hr_employees.id', ShiftAssignment::query()->overlapping($today, $today)->select('employee_id'))->count(),
                'hr.shift-assignments.index', 'Active employees without a default shift today');
        }

        return $items ? [['type' => 'list', 'title' => 'Requires attention', 'items' => $items]] : [];
    }

    private function attended(Record $r): bool
    {
        return $r->first_in !== null || $r->last_out !== null || in_array($r->classification, self::ATTENDED, true);
    }

    /**
     * Today, one group per employee (see the class comment).
     *
     * @return array{present: Collection, onLeave: Collection, absent: Collection, unknown: Collection, records: Collection, shifts: Collection}
     */
    private function day(User $user): array
    {
        $date = today()->toDateString();
        $employees = Employee::query()->visibleTo($user)->where('date_of_joining', '<=', $date)
            ->where(fn ($q) => $q->whereNull('last_working_date')->orWhere('last_working_date', '>=', $date))->get();
        $ids = $employees->pluck('id');

        $scheduled = collect();
        $shifts = [];
        foreach ($employees->chunk(200) as $chunk) {
            foreach ($this->schedules->resolveRange($chunk, $date, $date) as $id => $days) {
                if ($days[$date]->isScheduled()) {
                    $scheduled->push($id);
                    $shifts[$days[$date]->shiftName] = ($shifts[$days[$date]->shiftName] ?? 0) + 1;
                } elseif ($days[$date]->status === 'unassigned') {
                    $scheduled->push($id);
                    $shifts['No shift assigned'] = ($shifts['No shift assigned'] ?? 0) + 1;
                }
            }
        }

        $records = Record::query()->visibleTo($user)->whereIn('employee_id', $ids)->whereDate('date', $date)->get();
        // A check-in not processed yet. OUT punches are ignored: a night shift ends on the following day.
        $punched = Punch::query()->usable()->whereIn('employee_id', $ids->diff($records->pluck('employee_id')))->whereIn('punch_type', ['in', 'unknown'])
            ->where('occurred_at', '>=', today())->where('occurred_at', '<', today()->addDay())->pluck('employee_id');
        $present = $records->filter($this->attended(...))->pluck('employee_id')->merge($punched)->unique()->values();

        $onLeave = collect(array_keys($this->leave->between($ids->all(), $date, $date)))
            ->merge($records->whereIn('classification', ['paid_leave', 'unpaid_leave', 'half_day_leave'])->pluck('employee_id'))
            ->unique()->diff($present)->values();
        $absent = $records->where('classification', 'absent')->pluck('employee_id')->diff($present)->diff($onLeave)->values();

        return [
            'present' => $present, 'onLeave' => $onLeave, 'absent' => $absent, 'records' => $records,
            'unknown' => $scheduled->diff($present)->diff($onLeave)->diff($absent)->values(),
            'shifts' => collect($shifts),
        ];
    }
}
