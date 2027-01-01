<?php

namespace App\Modules\HR\Support;

use Carbon\CarbonImmutable;

/**
 * The schedule of one employee on one date. This is what Attendance, Overtime and Payroll consume.
 * It describes what was PLANNED; it says nothing about whether the person attended.
 */
final class ResolvedSchedule
{
    public function __construct(
        public readonly int $employeeId,
        public readonly string $date,
        public readonly ?int $calendarId,
        public readonly ?string $calendarName,
        public readonly string $calendarSource,       // employee | assignment | department | division | company | none
        public readonly ?string $holidayType,         // public | company | weekly_off | null (working day)
        public readonly ?string $holidayName,
        public readonly string $status,               // working | holiday_work | weekly_off | public_holiday | company_holiday | rest_day | unassigned | not_employed
        public readonly string $source,               // override | assignment | calendar_default | none
        public readonly ?int $shiftTypeId = null,
        public readonly ?string $shiftCode = null,
        public readonly ?string $shiftName = null,
        public readonly bool $overnight = false,
        public readonly ?CarbonImmutable $startsAt = null,
        public readonly ?CarbonImmutable $endsAt = null,
        public readonly ?int $grossMinutes = null,
        public readonly ?int $paidBreakMinutes = null,
        public readonly ?int $unpaidBreakMinutes = null,
        public readonly ?int $expectedMinutes = null,
        /** @var array<string, mixed> */
        public readonly array $rules = [],
        public readonly ?int $rosterEntryId = null,
        /** @var list<array{name: string, duration_minutes: int, is_paid: bool, start_time: ?string, end_time: ?string}> */
        public readonly array $breaks = [],
    ) {}

    public function isScheduled(): bool
    {
        return $this->status === 'working' || $this->status === 'holiday_work';
    }

    public function isHolidayWork(): bool
    {
        return $this->status === 'holiday_work';
    }

    public function isOverride(): bool
    {
        return $this->source === 'override';
    }

    /** Earliest clock-in recognised as belonging to this shift (not a grace period, not overtime). */
    public function checkInOpensAt(): ?CarbonImmutable
    {
        return $this->startsAt?->subMinutes((int) ($this->rules['check_in_window_minutes'] ?? 0));
    }

    public function checkOutClosesAt(): ?CarbonImmutable
    {
        return $this->endsAt?->addMinutes((int) ($this->rules['check_out_window_minutes'] ?? 0));
    }

    public function statusLabel(): string
    {
        return ['working' => 'Scheduled', 'holiday_work' => 'Holiday work', 'weekly_off' => 'Weekly off', 'public_holiday' => 'Public holiday',
            'company_holiday' => 'Company holiday', 'rest_day' => 'Rest day', 'unassigned' => 'No shift assigned', 'not_employed' => 'Not employed'][$this->status];
    }
}
