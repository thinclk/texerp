<?php

namespace Tests\Unit;

use App\Support\FinancialYear;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class FinancialYearTest extends TestCase
{
    private function aprilToMarch(): FinancialYear
    {
        return new FinancialYear(4, 1);
    }

    public function test_dates_before_april_belong_to_the_previous_year(): void
    {
        $fy = $this->aprilToMarch();

        $this->assertSame(2025, $fy->yearFor(CarbonImmutable::parse('2026-03-31 23:59:59')));
        $this->assertSame(2026, $fy->yearFor(CarbonImmutable::parse('2026-04-01 00:00:00')));
        $this->assertSame(2026, $fy->yearFor(CarbonImmutable::parse('2026-12-23')));
        $this->assertSame(2026, $fy->yearFor(CarbonImmutable::parse('2027-03-31')));
    }

    public function test_boundaries_and_label(): void
    {
        $fy = $this->aprilToMarch();

        $this->assertSame('2026-04-01 00:00:00', $fy->startOf(2026)->toDateTimeString());
        $this->assertSame('2027-03-31 23:59:59', $fy->endOf(2026)->toDateTimeString());
        $this->assertSame('2026-27', $fy->label(2026));
        $this->assertSame('2099-00', $fy->label(2099));
    }
}
