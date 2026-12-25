<?php

namespace App\Modules\HR\Support;

use Carbon\CarbonImmutable;

/** Clock arithmetic of shifts. A shift whose end is not after its start runs into the following day. */
final class ShiftMath
{
    public static function minutes(string $time): int
    {
        [$h, $m] = explode(':', $time);

        return (int) $h * 60 + (int) $m;
    }

    public static function isOvernight(string $start, string $end): bool
    {
        return self::minutes($end) <= self::minutes($start);
    }

    public static function duration(string $start, string $end): int
    {
        return (self::minutes($end) - self::minutes($start) + 1440) % 1440;
    }

    /** Minutes after the shift start at which a clock time falls (wrapping past midnight). */
    public static function offset(string $shiftStart, string $time): int
    {
        return self::duration($shiftStart, $time);
    }

    /**
     * @param  iterable<array{duration_minutes: int, is_paid: bool}>  $breaks  active breaks only
     * @return array{gross: int, breaks: int, paid: int, unpaid: int, productive: int, excluding_unpaid: int}
     */
    public static function summary(string $start, string $end, iterable $breaks): array
    {
        $gross = self::duration($start, $end);
        $paid = $unpaid = 0;
        foreach ($breaks as $break) {
            $break['is_paid'] ? $paid += (int) $break['duration_minutes'] : $unpaid += (int) $break['duration_minutes'];
        }

        return ['gross' => $gross, 'breaks' => $paid + $unpaid, 'paid' => $paid, 'unpaid' => $unpaid,
            'productive' => $gross - $paid - $unpaid, 'excluding_unpaid' => $gross - $unpaid];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} real start and end of a shift starting on $date */
    public static function interval(string $date, string $start, string $end): array
    {
        $from = CarbonImmutable::parse("{$date} {$start}");

        return [$from, $from->addMinutes(self::duration($start, $end))];
    }

    public static function hours(?int $minutes): string
    {
        return $minutes === null ? '—' : intdiv($minutes, 60).' h'.($minutes % 60 ? ' '.($minutes % 60).' m' : '');
    }
}
