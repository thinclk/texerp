<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Core\Models\Setting;
use Carbon\CarbonImmutable;

/** Payroll rules in the shared `settings` table. An empty value means the company has not decided. */
class PayrollSettings
{
    /** name => [label, hint, options or null for a number] */
    public const FIELDS = [
        'cycle_start_day' => ['Payroll month starts on day', 'Empty = the 1st (a system default).', null],
        'proration_basis' => ['Value of one day of a monthly salary', 'Needed for no-pay and part months.', ['calendar_days' => 'Salary / calendar days in the period', 'fixed_days' => 'Salary / a fixed number of days']],
        'fixed_days' => ['Fixed number of days', 'Only for the fixed basis.', null],
        'hours_per_day' => ['Paid hours in a day', 'Hourly value of a daily rate, and paid leave of hourly workers.', null],
        'ot_divisor_hours' => ['Hours in a month for the hourly rate', 'Overtime divisor for monthly salaries.', null],
        'daily_paid_holidays' => ['Pay holidays to daily-rated employees', '', ['yes' => 'Yes', 'no' => 'No']],
        'late_deduction' => ['Late arrival and early exit', '', ['none' => 'No deduction', 'per_minute' => 'Deduct the hourly rate per minute']],
        'statutory_contributions' => ['Statutory contributions', 'Required before payroll can be finalised.', ['apply' => 'Apply the active contribution rules', 'not_applicable' => 'Confirmed: none apply']],
        'income_tax' => ['Income tax deduction from salaries', 'Required before payroll can be finalised.', ['apply' => 'Apply the active tax rule', 'not_applicable' => 'Confirmed: none is deducted']],
        'net_rounding' => ['Round net pay to', 'Empty = cents.', ['1' => 'Whole rupees', '10' => 'Tens']],
    ];

    public function get(string $name): ?string
    {
        $value = Setting::query()->where('name', "payroll_{$name}")->value('value');

        return $value === null || $value === '' ? null : (string) $value;
    }

    /** @return array<string, ?string> */
    public function all(): array
    {
        return collect(array_keys(self::FIELDS))->mapWithKeys(fn ($n) => [$n => $this->get($n)])->all();
    }

    public function put(string $name, ?string $value): void
    {
        Setting::query()->updateOrCreate(['name' => "payroll_{$name}"], ['value' => $value ?? '']);
    }

    /** The period that ENDS in the given month (YYYY-MM). @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function period(string $month): array
    {
        $first = CarbonImmutable::parse("{$month}-01");
        $day = (int) ($this->get('cycle_start_day') ?? 1);
        if ($day <= 1) {
            return [$first, $first->endOfMonth()->startOfDay()];
        }
        $start = $first->subMonth()->setDay($day);

        return [$start, $start->addMonth()->subDay()];
    }
}
