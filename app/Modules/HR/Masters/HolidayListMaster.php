<?php

namespace App\Modules\HR\Masters;

use App\Modules\HR\Actions\SaveHolidayList;
use App\Modules\HR\Models\HolidayList;
use App\Modules\Organisation\Models\OrgModel;

class HolidayListMaster extends HrMaster
{
    public static function workspace(): array
    {
        return ['Shifts & Attendance', 'hr-time'];
    }

    public static function key(): string
    {
        return 'holiday-lists';
    }

    public static function model(): string
    {
        return HolidayList::class;
    }

    public static function title(): string
    {
        return 'Holiday Lists';
    }

    public static function noun(): string
    {
        return 'holiday list';
    }

    public static function permission(): string
    {
        return 'hr.holiday-lists';
    }

    public static function saveAction(): string
    {
        return SaveHolidayList::class;
    }

    public static function columns(): array
    {
        return ['code' => ['label' => 'Code', 'sort' => 'code'], 'name' => ['label' => 'Name', 'sort' => 'name'], 'period' => ['label' => 'Period', 'sort' => 'starts_on'], 'entries' => ['label' => 'Entries']];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return match ($column) {
            'period' => $record->starts_on->format('j M Y').' – '.$record->ends_on->format('j M Y'),
            'entries' => (string) $record->holidays()->count(),
            default => parent::cell($record, $column),
        };
    }

    public static function fields(): array
    {
        return [
            ...parent::fields(),
            ['name' => 'starts_on', 'label' => 'Start date', 'type' => 'date', 'required' => true],
            ['name' => 'ends_on', 'label' => 'End date', 'type' => 'date', 'required' => true],
        ];
    }

    public static function panel(): ?string
    {
        return 'hr.scheduling.holidays';
    }
}
