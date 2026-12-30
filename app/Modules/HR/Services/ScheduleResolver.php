<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\CalendarAssignment;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\Holiday;
use App\Modules\HR\Models\RosterEntry;
use App\Modules\HR\Models\ShiftAssignment;
use App\Modules\HR\Models\ShiftTypeVersion;
use App\Modules\HR\Models\WorkingCalendar;
use App\Modules\HR\Support\ResolvedSchedule;
use App\Modules\HR\Support\ShiftMath;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The single answer to "what is this employee scheduled to do on this date?". Read-only and free of UI concerns.
 * It does not authorise: callers pass only employees the viewer may see.
 *
 * Shift precedence:    1 roster override  2 employee default shift assignment  3 calendar default shift  4 unassigned.
 * Calendar precedence: 1 employee calendar assignment (then the calendar on the shift assignment)
 *                      2 department  3 division  4 company default calendar.
 * Holiday status is decided separately: calendar weekly pattern, then active holiday-list entries for that date
 * (an entry for the employee's calendar beats a general one; public beats company beats weekly off).
 * An overnight shift belongs to the date it STARTS on. Shift times, breaks and rules come from the version
 * effective on the date, so later configuration changes do not rewrite the past.
 */
class ScheduleResolver
{
    public function resolve(Employee $employee, string|\DateTimeInterface $date): ResolvedSchedule
    {
        $day = CarbonImmutable::parse($date)->toDateString();

        return $this->resolveRange(collect([$employee]), $day, $day)[$employee->id][$day];
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array<string, ResolvedSchedule>> employee id => date => schedule
     */
    public function resolveRange(Collection $employees, string $from, string $to): array
    {
        $ids = $employees->pluck('id')->all();
        $entries = RosterEntry::query()->active()->whereIn('employee_id', $ids)->whereBetween('date', [$from, $to])->get()
            ->keyBy(fn ($e) => $e->employee_id.'|'.$e->date->toDateString());
        $assignments = ShiftAssignment::query()->overlapping($from, $to)->whereIn('employee_id', $ids)->get()->groupBy('employee_id');
        $calendarAssignments = CalendarAssignment::query()->whereDate('effective_from', '<=', $to)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from))->get();
        $calendars = WorkingCalendar::query()->with('versions')->get()->keyBy('id');
        $holidays = Holiday::query()->whereBetween('date', [$from, $to])
            ->whereHas('list', fn ($q) => $q->where('is_active', true))->get()->groupBy(fn ($h) => $h->date->toDateString());
        $versions = ShiftTypeVersion::query()->orderBy('effective_from')->get()->groupBy('shift_type_id');
        // Department and division calendars follow the assignment the employee had ON the date.
        $history = app(AssignmentHistory::class);
        $transfers = $history->transfers($ids);

        $out = [];
        $end = CarbonImmutable::parse($to);
        foreach ($employees as $employee) {
            for ($day = CarbonImmutable::parse($from); $day <= $end; $day = $day->addDay()) {
                $date = $day->toDateString();
                $out[$employee->id][$date] = $this->one($employee, $day, $entries->get($employee->id.'|'.$date),
                    $assignments->get($employee->id, collect()), $calendarAssignments, $calendars, $holidays->get($date, collect()), $versions,
                    $history->homeOn($employee, $date, $transfers->get($employee->id)));
            }
        }

        return $out;
    }

    private function one(Employee $e, CarbonImmutable $day, ?RosterEntry $entry, Collection $assignments, Collection $calendarAssignments, Collection $calendars, Collection $holidays, Collection $versions, array $home): ResolvedSchedule
    {
        $date = $day->toDateString();
        $covers = fn ($a) => $a->effective_from->toDateString() <= $date && ($a->effective_to === null || $a->effective_to->toDateString() >= $date);
        $assignment = $assignments->first($covers);

        // Calendar
        $scoped = $calendarAssignments->filter($covers);
        $pick = [
            'employee' => $scoped->first(fn ($a) => $a->scope_type === 'employee' && (int) $a->employee_id === $e->id)?->working_calendar_id,
            'assignment' => $assignment?->working_calendar_id,
            'department' => $scoped->first(fn ($a) => $a->scope_type === 'department' && (int) $a->department_id === (int) $home['department_id'])?->working_calendar_id,
            'division' => $scoped->first(fn ($a) => $a->scope_type === 'division' && (int) $a->division_id === (int) $home['division_id'])?->working_calendar_id,
            'company' => $calendars->first(fn ($c) => $c->is_default)?->id,
        ];
        $calendarSource = 'none';
        $calendar = null;
        foreach ($pick as $source => $id) {
            if ($id && $calendars->has($id)) {
                [$calendar, $calendarSource] = [$calendars[$id], $source];
                break;
            }
        }
        $pattern = $calendar ? $this->effective($calendar->versions, $date) : null;

        // Holiday classification
        $holidayType = $pattern && ! in_array($day->dayOfWeekIso, $pattern->working_days, true) ? 'weekly_off' : null;
        $holidayName = $holidayType ? 'Weekly off' : null;
        $rank = ['public' => 3, 'company' => 2, 'weekly_off' => 1, 'working_day' => 0];
        $holiday = $holidays->filter(fn ($h) => $h->working_calendar_id === null || (int) $h->working_calendar_id === (int) $calendar?->id)
            ->sortByDesc(fn ($h) => ($h->working_calendar_id === null ? 0 : 10) + $rank[$h->type])->first();
        if ($holiday) {
            $holidayType = $holiday->type === 'working_day' ? null : $holiday->type;
            $holidayName = $holidayType ? $holiday->description : null;
        }

        $base = [$e->id, $date, $calendar?->id, $calendar?->name, $calendarSource, $holidayType, $holidayName];

        if (($e->date_of_joining && $date < $e->date_of_joining->toDateString()) || ($e->last_working_date && $date > $e->last_working_date->toDateString())) {
            return new ResolvedSchedule(...$base, status: 'not_employed', source: 'none');
        }
        $offStatus = ['public' => 'public_holiday', 'company' => 'company_holiday', 'weekly_off' => 'weekly_off'][$holidayType] ?? null;

        if ($entry?->kind === 'rest') {
            return new ResolvedSchedule(...$base, status: $offStatus ?? 'rest_day', source: 'override', rosterEntryId: $entry->id);
        }

        [$shiftId, $source] = match (true) {
            $entry !== null => [$entry->shift_type_id, 'override'],
            $assignment !== null => [$assignment->shift_type_id, 'assignment'],
            (bool) $pattern?->default_shift_type_id => [$pattern->default_shift_type_id, 'calendar_default'],
            default => [null, 'none'],
        };
        $version = $shiftId ? $this->effective($versions->get($shiftId, collect()), $date) : null;

        if ($version === null) {
            return new ResolvedSchedule(...$base, status: $offStatus ?? 'unassigned', source: 'none', rosterEntryId: $entry?->id);
        }

        // A non-working day stays non-working unless someone explicitly rostered it.
        $status = $offStatus === null ? 'working' : ($source === 'override' ? 'holiday_work' : $offStatus);
        $s = $version->snapshot;
        $scheduled = $status === 'working' || $status === 'holiday_work';
        [$startsAt, $endsAt] = $scheduled ? ShiftMath::interval($date, $s['start_time'], $s['end_time']) : [null, null];
        $sum = ShiftMath::summary($s['start_time'], $s['end_time'], $s['breaks']);

        return new ResolvedSchedule(
            ...$base, status: $status, source: $source, shiftTypeId: (int) $shiftId, shiftCode: $s['code'], shiftName: $s['name'],
            overnight: ShiftMath::isOvernight($s['start_time'], $s['end_time']), startsAt: $startsAt, endsAt: $endsAt,
            grossMinutes: $scheduled ? $sum['gross'] : null, paidBreakMinutes: $scheduled ? $sum['paid'] : null, unpaidBreakMinutes: $scheduled ? $sum['unpaid'] : null,
            expectedMinutes: $s['expected_ordinary_minutes'] ?? $s['rule']['expected_ordinary_minutes'] ?? null, rules: $s['rule'], rosterEntryId: $entry?->id,
            breaks: $scheduled ? array_values($s['breaks']) : [],
        );
    }

    /** The latest version that had started by $date. */
    private function effective(Collection $versions, string $date): mixed
    {
        return $versions->filter(fn ($v) => $v->effective_from->toDateString() <= $date)->last();
    }
}
