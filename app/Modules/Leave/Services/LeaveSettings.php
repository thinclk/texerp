<?php

namespace App\Modules\Leave\Services;

use App\Modules\Core\Models\Setting;
use Carbon\CarbonImmutable;

/** Leave settings in the shared `settings` table. */
class LeaveSettings
{
    public const YEAR_START = 'leave_year_start';

    public const SELF_APPROVAL = 'leave_allow_self_approval';

    /** MM-DD on which a leave year begins. The default (1 January) is a system default, not a confirmed policy. */
    public function yearStart(): string
    {
        return Setting::query()->where('name', self::YEAR_START)->value('value') ?: '01-01';
    }

    public function allowsSelfApproval(): bool
    {
        return Setting::query()->where('name', self::SELF_APPROVAL)->value('value') === '1';
    }

    public function put(string $name, string $value): void
    {
        Setting::query()->updateOrCreate(['name' => $name], ['value' => $value]);
    }

    public function yearOf(string|\DateTimeInterface $date): int
    {
        $day = CarbonImmutable::parse($date);

        return $day->format('m-d') >= $this->yearStart() ? $day->year : $day->year - 1;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} first and last day of a leave year */
    public function bounds(int $year): array
    {
        $from = CarbonImmutable::parse("{$year}-".$this->yearStart());

        return [$from, $from->addYear()->subDay()];
    }
}
