<?php

namespace App\Modules\HR\Support;

/** Whether a set of breaks fits inside a shift. */
final class BreakRules
{
    /**
     * @param  list<array<string, mixed>>  $breaks
     * @return list<string>
     */
    public static function problems(string $start, string $end, array $breaks): array
    {
        $gross = ShiftMath::duration($start, $end);
        $problems = [];
        $total = 0;
        $windows = [];
        foreach ($breaks as $break) {
            if (! ($break['is_active'] ?? true)) {
                continue;
            }
            $name = $break['name'];
            $total += (int) $break['duration_minutes'];
            $from = $break['start_time'] ?? null;
            $to = $break['end_time'] ?? null;
            if (! $from && ! $to) {
                continue;
            }
            if (! $from || ! $to) {
                $problems[] = "{$name}: give both a start and an end time, or neither.";

                continue;
            }
            $a = ShiftMath::offset($start, $from);
            $b = ShiftMath::offset($start, $to);
            if ($a >= $b || $b > $gross) {
                $problems[] = "{$name}: the break must lie inside the shift.";

                continue;
            }
            if ($b - $a !== (int) $break['duration_minutes']) {
                $problems[] = "{$name}: the duration does not match the start and end times.";
            }
            foreach ($windows as [$x, $y, $other]) {
                if ($a < $y && $x < $b) {
                    $problems[] = "{$name} overlaps {$other}.";
                }
            }
            $windows[] = [$a, $b, $name];
        }
        if ($total >= $gross) {
            $problems[] = 'The breaks must be shorter than the shift.';
        }

        return $problems;
    }
}
