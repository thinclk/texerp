<?php

namespace App\Modules\Attendance\Services;

use App\Modules\HR\Support\ResolvedSchedule;
use Carbon\CarbonImmutable;

/**
 * Pure interpretation of one employee-day: schedule + rules + punches (+ an approved correction) => figures,
 * classification and exceptions. No database, no clock: the same input always gives the same result.
 * It never invents a punch and never calculates pay or approved overtime.
 */
class AttendanceCalculator
{
    private const OFF = ['weekly_off', 'public_holiday', 'company_holiday', 'rest_day'];

    /**
     * @param  array{
     *   schedule: ResolvedSchedule, rules: array<string, mixed>,
     *   punches: list<array{id: int, at: CarbonImmutable, type: string}>,
     *   outside: list<array{id: int, at: CarbonImmutable, type: string}>,
     *   conflicting: list<array{id: int, at: CarbonImmutable, type: string}>,
     *   correction: ?array{in: ?CarbonImmutable, out: ?CarbonImmutable, classification: ?string},
     *   closed: bool, dataComplete: bool, holidays: array<string, ?string>, duplicateSeconds: int
     * }  $input
     * @return array{values: array<string, mixed>, exceptions: array<string, array{0: string, 1: string}>, snapshot: array<string, mixed>}
     */
    public function calculate(array $input): array
    {
        $s = $input['schedule'];
        $rules = $input['rules'];
        $scheduled = $s->isScheduled();
        $correction = $input['correction'];
        $exceptions = [];
        $flag = function (string $type, string $severity, string $message) use (&$exceptions) {
            $exceptions[$type] = [$severity, $message];
        };

        $input['outside'] && $flag('unmatched_punch', 'critical', 'Check-in outside the recognition window: '.$this->times($input['outside']).'.');
        $input['conflicting'] && $flag('conflicting_shift', 'critical', 'Check-in could belong to more than one shift: '.$this->times($input['conflicting']).'.');

        // Drop repeats of the same kind within the duplicate window (the raw rows stay).
        $punches = [];
        $repeats = [];
        foreach ($input['punches'] as $p) {
            $last = end($punches);
            if ($last && $last['type'] === $p['type'] && $p['at']->getTimestamp() - $last['at']->getTimestamp() <= $input['duplicateSeconds']) {
                $repeats[] = $p;
            } else {
                $punches[] = $p;
            }
        }
        $repeats && $flag('duplicate_punch', 'warning', 'Repeated check-ins ignored: '.$this->times($repeats).'.');

        $punchMethod = $rules['punch_method'] ?? null;
        $hoursMethod = $rules['hours_method'] ?? null;
        $explicit = $punches !== [] && ! array_filter($punches, fn ($p) => $p['type'] === 'unknown');
        if (! $scheduled && $explicit) { // no shift rule to apply: explicit IN/OUT needs no interpretation
            $punchMethod ??= 'explicit_in_out';
            $hoursMethod ??= 'matched_intervals';
        }
        $configured = $punchMethod !== null && $hoursMethod !== null;

        $firstIn = $lastOut = null;
        $intervals = [];
        $gaps = 0;
        $complete = false;
        $closed = $input['closed'];

        if ($punches !== [] && $punchMethod !== null) {
            [$intervals, $roles, $irregular] = $this->pair($punches, $punchMethod);
            $ins = array_values(array_filter($roles, fn ($r) => $r[0] === 'in'));
            $outs = array_values(array_filter($roles, fn ($r) => $r[0] === 'out'));
            $firstIn = $ins[0][1] ?? null;
            $lastOut = $outs ? end($outs)[1] : null;
            $missingIn = $roles[0][0] !== 'in';
            $missingOut = end($roles)[0] !== 'out';
            for ($i = 1; $i < count($intervals); $i++) {
                $gaps += $this->minutes($intervals[$i - 1][1], $intervals[$i][0]);
            }

            if ($hoursMethod === 'matched_intervals') {
                $complete = ! $irregular && ! $missingIn && ! $missingOut;
                $irregular && $flag('invalid_sequence', 'critical', 'IN and OUT punches are not in a valid order.');
            } else {
                $complete = ! $missingIn && ! $missingOut;
                $irregular && $flag('invalid_sequence', 'warning', 'IN and OUT punches are not in a valid order.');
                $intervals = $complete ? [[$firstIn, $lastOut]] : [];
            }
            if ($closed && ! $correction) {
                $missingIn && $flag('missing_in', 'critical', 'No IN check-in.');
                $missingOut && $flag('missing_out', 'critical', 'No OUT check-in.');
            }
        }

        // An approved correction supplies reviewed times; the raw punches are untouched.
        $corrected = false;
        if ($correction && ($correction['in'] || $correction['out'])) {
            $firstIn = $correction['in'] ?? $firstIn;
            $lastOut = $correction['out'] ?? $lastOut;
            if ($firstIn && $lastOut && $lastOut->gt($firstIn)) {
                $intervals = [[$firstIn, $lastOut]];
                $complete = $corrected = true;
                $gaps = 0;
                unset($exceptions['missing_in'], $exceptions['missing_out'], $exceptions['invalid_sequence'], $exceptions['unmatched_punch'], $exceptions['conflicting_shift']);
            } else {
                $complete = false;
                $flag($firstIn ? 'missing_out' : 'missing_in', 'critical', 'The corrected times are still incomplete.');
            }
        }
        if (! $corrected && $punches !== [] && ! $configured) {
            $flag('missing_config', 'critical', 'The punch interpretation or working-hour method is not configured for this shift.');
        }

        $worked = null;
        if ($complete && ($configured || $corrected)) {
            $worked = array_sum(array_map(fn ($i) => $this->minutes($i[0], $i[1]), $intervals));
        }

        $paid = $scheduled ? (int) $s->paidBreakMinutes : 0;
        $unpaid = $scheduled ? (int) $s->unpaidBreakMinutes : 0;
        $adjusted = null;
        if ($worked !== null) {
            // Breaks already left out by IN/OUT intervals are never subtracted a second time.
            $excluded = $hoursMethod === 'matched_intervals' && ! $corrected ? $gaps : 0;
            $adjusted = $worked + min(max(0, $excluded - $unpaid), $paid)
                - (($rules['deduct_unpaid_breaks'] ?? false) ? max(0, $unpaid - $excluded) : 0);
            $adjusted = max(0, $adjusted);
        }

        // Lateness and early exit are measured deviations; nothing here is deductible money or time.
        $late = $early = null;
        $isLate = $isEarly = false;
        if ($scheduled && $firstIn) {
            $late = max(0, $this->minutes($s->startsAt, $firstIn));
            $isLate = $late > (int) ($rules['late_entry_grace_minutes'] ?? 0);
            $isLate && $flag('late_entry', 'warning', "Arrived {$late} minutes after the scheduled start.");
        }
        if ($scheduled && $lastOut && ($closed || $corrected)) {
            $early = max(0, $this->minutes($lastOut, $s->endsAt));
            $isEarly = $early > (int) ($rules['early_exit_grace_minutes'] ?? 0);
            $isEarly && $flag('early_exit', 'warning', "Left {$early} minutes before the scheduled end.");
        }

        $segments = $this->segments($intervals, $input['holidays']);
        $ot = $this->overtimeCandidates($segments, $s, $rules, $worked !== null);

        // Classification
        $has = $input['punches'] !== [] || $corrected;
        $processing = 'processed';
        $off = in_array($s->status, self::OFF, true);
        $offClass = $s->status === 'rest_day' ? 'rest_day' : ($off ? $s->status : null);
        $holidayClass = ['public' => 'public_holiday', 'company' => 'company_holiday', 'weekly_off' => 'weekly_off'][$s->holidayType] ?? null;

        if ($s->status === 'not_employed') {
            $class = 'not_employed';
            $has && $flag('unscheduled', 'warning', 'Check-ins outside the employment period.');
        } elseif (! $has) {
            if ($input['outside'] || $input['conflicting']) {
                [$class, $processing] = ['pending', 'pending'];
            } elseif ($off) {
                $class = $offClass;
            } elseif ($s->status === 'unassigned') {
                [$class, $processing] = ['pending', 'needs_config'];
                $flag('unassigned_shift', 'warning', 'No shift is assigned for this working day.');
            } elseif (! $closed) {
                [$class, $processing] = ['pending', 'pending'];
            } elseif ($s->isHolidayWork()) {
                $class = $input['dataComplete'] ? ($holidayClass ?? 'pending') : 'pending';
                $processing = $input['dataComplete'] ? 'processed' : 'pending';
                $flag('holiday_discrepancy', 'warning', 'Scheduled for holiday work but no check-ins were recorded.');
            } elseif ($input['dataComplete']) {
                $class = 'absent';
            } else {
                [$class, $processing] = ['pending', 'pending'];
                $flag('no_punches', 'critical', 'No check-ins, and the source data for this date is not yet confirmed complete.');
            }
        } elseif (! $closed && ! $corrected) {
            [$class, $processing] = ['pending', 'pending'];
        } elseif (! $configured && ! $corrected) {
            [$class, $processing] = ['pending', 'needs_config'];
        } elseif ($worked === null) {
            [$class, $processing] = ['pending', 'pending'];
        } elseif ($off) {
            $class = $s->holidayType ? 'holiday_worked' : 'unscheduled_work';
            $s->holidayType && $flag('holiday_discrepancy', 'warning', 'Worked on a holiday or weekly off without being scheduled.');
            $flag('unscheduled', 'warning', 'Attendance without a scheduled shift.');
        } elseif ($s->status === 'unassigned') {
            $class = 'unscheduled_work';
            $flag('unassigned_shift', 'warning', 'No shift is assigned for this working day.');
            $flag('unscheduled', 'warning', 'Attendance without a scheduled shift.');
        } elseif ($s->isHolidayWork()) {
            $class = 'holiday_worked';
        } else {
            $class = $this->threshold($adjusted, $rules);
            if ($class === null) {
                [$class, $processing] = ['pending', 'needs_config'];
                $flag('missing_config', 'critical', 'The worked time falls between the configured thresholds; review it.');
            } elseif (($rules['full_day_minutes'] ?? null) === null && ($rules['half_day_minutes'] ?? null) === null && ($rules['absent_below_minutes'] ?? null) === null) {
                $flag('missing_config', 'warning', 'No full-day, half-day or absent threshold is configured; confirm the classification.');
            }
        }
        if ($correction && $correction['classification']) {
            [$class, $processing] = [$correction['classification'], 'processed'];
            unset($exceptions['no_punches'], $exceptions['missing_config'], $exceptions['missing_in'], $exceptions['missing_out']);
        }

        $all = $corrected ? [$firstIn, $lastOut] : array_map(fn ($p) => $p['at'], $punches);
        $elapsed = count($all) > 1 ? $this->minutes($all[0], end($all)) : null;

        return [
            'values' => [
                'first_in' => $firstIn, 'last_out' => $lastOut, 'elapsed_minutes' => $elapsed, 'worked_minutes' => $worked,
                'break_minutes' => $worked === null ? null : $gaps, 'paid_break_minutes' => $scheduled ? $paid : null,
                'unpaid_break_minutes' => $scheduled ? $unpaid : null, 'adjusted_minutes' => $adjusted,
                'late_minutes' => $late, 'early_minutes' => $early, 'is_late' => $isLate, 'is_early' => $isEarly,
                ...$ot, 'classification' => $class, 'processing_status' => $processing,
            ],
            'exceptions' => $exceptions,
            'snapshot' => [
                'punches' => array_map(fn ($p) => ['id' => $p['id'], 'at' => $p['at']->format('Y-m-d H:i:s'), 'type' => $p['type']], $input['punches']),
                'segments' => array_map(fn ($g) => ['from' => $g['from']->format('Y-m-d H:i:s'), 'to' => $g['to']->format('Y-m-d H:i:s'), 'holiday_type' => $g['holiday_type']], $segments),
                'punch_method' => $punchMethod, 'hours_method' => $hoursMethod, 'corrected' => $corrected,
            ],
        ];
    }

    /** null = the configured thresholds do not decide this duration. */
    private function threshold(int $minutes, array $rules): ?string
    {
        $full = $rules['full_day_minutes'] ?? null;
        $half = $rules['half_day_minutes'] ?? null;
        $absent = $rules['absent_below_minutes'] ?? null;

        if ($absent !== null && $minutes < $absent) {
            return 'absent';
        }
        if ($full !== null) {
            return $minutes >= $full ? 'present' : ($half !== null && $minutes >= $half ? 'half_day' : null);
        }

        return $half !== null && $minutes < $half ? null : 'present';
    }

    /**
     * @return array{0: list<array{0: CarbonImmutable, 1: CarbonImmutable}>, 1: list<array{0: string, 1: CarbonImmutable}>, 2: bool}
     *                                                                                                                               intervals, role of each punch, irregular order
     */
    private function pair(array $punches, string $method): array
    {
        $intervals = $roles = [];
        $open = null;
        $irregular = false;
        foreach ($punches as $i => $p) {
            $role = $method === 'alternating' ? ($i % 2 === 0 ? 'in' : 'out')
                : match ($p['type']) {
                    'in', 'break_in' => 'in', 'out', 'break_out' => 'out', default => 'unknown'
                };
            $roles[] = [$role, $p['at']];
            if ($role === 'in') {
                $open === null ? $open = $p['at'] : $irregular = true;
            } elseif ($role === 'out' && $open !== null) {
                $intervals[] = [$open, $p['at']];
                $open = null;
            } elseif ($role === 'unknown' || $i > 0) {
                $irregular = true; // a leading OUT or a trailing IN is a missing punch, not a wrong order
            }
        }

        return [$intervals, $roles, $irregular];
    }

    /** Worked intervals cut at midnight, each labelled with the holiday classification of its calendar date. */
    private function segments(array $intervals, array $holidays): array
    {
        $out = [];
        foreach ($intervals as [$from, $to]) {
            while ($from->lt($to)) {
                $end = $from->addDay()->startOfDay()->min($to);
                $out[] = ['from' => $from, 'to' => $end, 'holiday_type' => $holidays[$from->toDateString()] ?? null];
                $from = $end;
            }
        }

        return $out;
    }

    /** Candidate time only. Each minute lands in at most one bucket: holiday, else before/after, else other. */
    private function overtimeCandidates(array $segments, ResolvedSchedule $s, array $rules, bool $measurable): array
    {
        $ot = ['ot_before_minutes' => 0, 'ot_after_minutes' => 0, 'ot_holiday_minutes' => 0, 'ot_other_minutes' => 0];
        if (! $measurable) {
            return $ot;
        }
        $early = $rules['identify_early_overtime'] ?? false;
        $lateOt = $rules['identify_late_overtime'] ?? false;
        $holiday = $rules['identify_holiday_overtime'] ?? false;

        foreach ($segments as $g) {
            if ($holiday && $g['holiday_type'] !== null) {
                $ot['ot_holiday_minutes'] += $this->minutes($g['from'], $g['to']);
            } elseif ($s->isScheduled()) {
                if ($early && $g['from']->lt($s->startsAt)) {
                    $ot['ot_before_minutes'] += $this->minutes($g['from'], $g['to']->min($s->startsAt));
                }
                if ($lateOt && $g['to']->gt($s->endsAt)) {
                    $ot['ot_after_minutes'] += $this->minutes($g['from']->max($s->endsAt), $g['to']);
                }
            } elseif ($early || $lateOt) {
                $ot['ot_other_minutes'] += $this->minutes($g['from'], $g['to']);
            }
        }

        return $ot;
    }

    /** Whole clock minutes between two moments (seconds are ignored); negative when $to is earlier. */
    private function minutes(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return intdiv($to->getTimestamp(), 60) - intdiv($from->getTimestamp(), 60);
    }

    private function times(array $punches): string
    {
        return implode(', ', array_map(fn ($p) => $p['at']->format('j M H:i'), $punches));
    }
}
