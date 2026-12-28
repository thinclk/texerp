<?php

namespace App\Modules\HR\Masters;

use App\Modules\HR\Actions\SaveWorkingTimeRule;
use App\Modules\HR\Models\WorkingTimeRule;
use App\Modules\Organisation\Models\OrgModel;

class WorkingTimeRuleMaster extends HrMaster
{
    public static function key(): string
    {
        return 'working-time-rules';
    }

    public static function model(): string
    {
        return WorkingTimeRule::class;
    }

    public static function title(): string
    {
        return 'Working Time Rules';
    }

    public static function noun(): string
    {
        return 'working time rule';
    }

    public static function permission(): string
    {
        return 'hr.working-time-rules';
    }

    public static function saveAction(): string
    {
        return SaveWorkingTimeRule::class;
    }

    public static function columns(): array
    {
        return ['code' => ['label' => 'Code', 'sort' => 'code'], 'name' => ['label' => 'Name', 'sort' => 'name'], 'grace' => ['label' => 'Grace (late / early)'], 'window' => ['label' => 'Recognition window (before / after)']];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return match ($column) {
            'grace' => "{$record->late_entry_grace_minutes} / {$record->early_exit_grace_minutes} min",
            'window' => "{$record->check_in_window_minutes} / {$record->check_out_window_minutes} min",
            default => parent::cell($record, $column),
        };
    }

    public static function defaults(): array
    {
        return ['late_entry_grace_minutes' => '0', 'early_exit_grace_minutes' => '0', 'check_in_window_minutes' => '0', 'check_out_window_minutes' => '0', 'overtime_requires_approval' => true];
    }

    public static function fields(): array
    {
        $minutes = fn (string $name, string $label, bool $required = false, ?string $hint = null) => ['name' => $name, 'label' => $label, 'type' => 'number', 'required' => $required, 'hint' => $hint];

        return [
            ...parent::fields(),
            $minutes('late_entry_grace_minutes', 'Late-entry grace (minutes)', true),
            $minutes('early_exit_grace_minutes', 'Early-exit grace (minutes)', true),
            $minutes('check_in_window_minutes', 'Check-in recognised before start (minutes)', true, 'A recognition window, not a grace period or overtime.'),
            $minutes('check_out_window_minutes', 'Check-out recognised after end (minutes)', true),
            $minutes('expected_ordinary_minutes', 'Expected ordinary working minutes (optional)', false, 'Leave empty until confirmed.'),
            $minutes('full_day_minutes', 'Full-day threshold, minutes (optional)'),
            $minutes('half_day_minutes', 'Half-day threshold, minutes (optional)'),
            $minutes('absent_below_minutes', 'Absent below, minutes (optional)'),
            ['name' => 'punch_method', 'label' => 'Punch interpretation (optional)', 'type' => 'select'],
            ['name' => 'hours_method', 'label' => 'Working-hour calculation (optional)', 'type' => 'select'],
            ['name' => 'deduct_unpaid_breaks', 'label' => 'Deduct unrecorded unpaid breaks', 'type' => 'checkbox'],
            ['name' => 'identify_early_overtime', 'label' => 'Identify potential early overtime', 'type' => 'checkbox'],
            ['name' => 'identify_late_overtime', 'label' => 'Identify potential late overtime', 'type' => 'checkbox'],
            ['name' => 'identify_holiday_overtime', 'label' => 'Identify potential holiday overtime', 'type' => 'checkbox'],
            ['name' => 'overtime_requires_approval', 'label' => 'Overtime needs approval', 'type' => 'checkbox'],
        ];
    }

    public static function options(string $field, ?OrgModel $record = null): array
    {
        return match ($field) {
            'punch_method' => WorkingTimeRule::PUNCH_METHODS,
            'hours_method' => WorkingTimeRule::HOURS_METHODS,
            default => [],
        };
    }
}
