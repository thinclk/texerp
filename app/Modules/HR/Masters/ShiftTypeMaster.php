<?php

namespace App\Modules\HR\Masters;

use App\Modules\HR\Actions\SaveShiftType;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Models\WorkingTimeRule;
use App\Modules\HR\Support\ShiftMath;
use App\Modules\Organisation\Models\OrgModel;

class ShiftTypeMaster extends HrMaster
{
    public static function workspace(): array
    {
        return ['Shifts & Attendance', 'hr-time'];
    }

    public static function key(): string
    {
        return 'shift-types';
    }

    public static function model(): string
    {
        return ShiftType::class;
    }

    public static function title(): string
    {
        return 'Shift Types';
    }

    public static function noun(): string
    {
        return 'shift type';
    }

    public static function permission(): string
    {
        return 'hr.shift-types';
    }

    public static function saveAction(): string
    {
        return SaveShiftType::class;
    }

    public static function columns(): array
    {
        return ['code' => ['label' => 'Code', 'sort' => 'code'], 'name' => ['label' => 'Name', 'sort' => 'name'], 'hours' => ['label' => 'Hours', 'sort' => 'start_time'], 'duration' => ['label' => 'Duration'], 'rule' => ['label' => 'Working time rule']];
    }

    public static function with(): array
    {
        return ['rule'];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return match ($column) {
            'hours' => substr($record->start_time, 0, 5).' – '.substr($record->end_time, 0, 5).($record->isOvernight() ? ' (next day)' : ''),
            'duration' => ShiftMath::hours($record->grossMinutes()),
            'rule' => $record->rule?->name ?? '—',
            default => parent::cell($record, $column),
        };
    }

    public static function fields(): array
    {
        return [
            ...parent::fields(),
            ['name' => 'start_time', 'label' => 'Start time', 'type' => 'time', 'required' => true],
            ['name' => 'end_time', 'label' => 'End time', 'type' => 'time', 'required' => true, 'hint' => 'At or before the start time means the following day.'],
            ['name' => 'working_time_rule_id', 'label' => 'Working time rule', 'type' => 'select', 'required' => true],
            ['name' => 'expected_ordinary_minutes', 'label' => 'Expected ordinary working minutes (optional)', 'type' => 'number', 'hint' => 'Independent of the shift length. Leave empty until confirmed.'],
        ];
    }

    public static function options(string $field, ?OrgModel $record = null): array
    {
        return $field === 'working_time_rule_id'
            ? WorkingTimeRule::query()->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $record?->working_time_rule_id))->orderBy('name')->pluck('name', 'id')->all()
            : [];
    }

    public static function panel(): ?string
    {
        return 'hr.scheduling.breaks';
    }
}
