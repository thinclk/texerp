<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Resolves financial-year boundaries from the configured start month/day.
 *
 * Defaults to 1 April – 31 March (config/tex.php). A financial year is
 * labelled by the calendar year in which it starts, e.g. 2026 => 2026-04-01
 * to 2027-03-31.
 */
final class FinancialYear
{
    public function __construct(
        private readonly int $startMonth,
        private readonly int $startDay,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            (int) config('tex.financial_year.start_month'),
            (int) config('tex.financial_year.start_day'),
        );
    }

    /** The start year of the financial year that contains the given date. */
    public function yearFor(CarbonInterface $date): int
    {
        $start = CarbonImmutable::create($date->year, $this->startMonth, $this->startDay)->startOfDay();

        return $date->startOfDay()->lt($start) ? $date->year - 1 : $date->year;
    }

    public function startOf(int $startYear): CarbonImmutable
    {
        return CarbonImmutable::create($startYear, $this->startMonth, $this->startDay)->startOfDay();
    }

    public function endOf(int $startYear): CarbonImmutable
    {
        return $this->startOf($startYear + 1)->subDay()->endOfDay();
    }

    /** A display label such as "2026-27". */
    public function label(int $startYear): string
    {
        return $startYear.'-'.substr((string) ($startYear + 1), -2);
    }
}
