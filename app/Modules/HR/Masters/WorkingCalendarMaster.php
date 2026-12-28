<?php

namespace App\Modules\HR\Masters;

use App\Modules\HR\Actions\SaveWorkingCalendar;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Models\WorkingCalendar;
use App\Modules\Organisation\Models\OrgModel;

class WorkingCalendarMaster extends HrMaster
{
    public static function workspace(): array
    {
        return ['Shifts & Attendance', 'hr-time'];
    }

    public static function key(): string
    {
        return 'working-calendars';
    }

    public static function model(): string
    {
        return WorkingCalendar::class;
    }

    public static function title(): string
    {
        return 'Working Calendars';
    }

    public static function noun(): string
    {
        return 'working calendar';
    }

    public static function permission(): string
    {
        return 'hr.working-calendars';
    }

    public static function saveAction(): string
    {
        return SaveWorkingCalendar::class;
    }

    public static function columns(): array
    {
        return ['code' => ['label' => 'Code', 'sort' => 'code'], 'name' => ['label' => 'Name', 'sort' => 'name'], 'days' => ['label' => 'Working days'], 'default' => ['label' => 'Company default']];
    }

    public static function with(): array
    {
        return ['versions'];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return match ($column) {
            'days' => implode(', ', array_map(fn ($d) => substr(WorkingCalendar::WEEKDAYS[$d], 0, 3), $record->workingDays())),
            'default' => $record->is_default ? 'Yes' : '—',
            default => parent::cell($record, $column),
        };
    }

    public static function defaults(): array
    {
        return array_combine(array_map(fn ($d) => "day_{$d}", range(1, 6)), array_fill(0, 6, true));
    }

    public static function fields(): array
    {
        $days = [];
        foreach (WorkingCalendar::WEEKDAYS as $n => $label) {
            $days[] = ['name' => "day_{$n}", 'label' => "{$label} is a working day", 'type' => 'checkbox'];
        }

        return [...parent::fields(), ...$days, ['name' => 'default_shift_type_id', 'label' => 'Default shift (optional)', 'type' => 'select', 'hint' => 'Used only for employees with no shift of their own. Changes apply from today.']];
    }

    public static function options(string $field, ?OrgModel $record = null): array
    {
        return $field === 'default_shift_type_id' ? ShiftType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all() : [];
    }

    public static function panel(): ?string
    {
        return 'hr.scheduling.calendar-assignments';
    }
}
