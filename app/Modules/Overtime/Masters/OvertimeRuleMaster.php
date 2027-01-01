<?php

namespace App\Modules\Overtime\Masters;

use App\Modules\HR\Masters\HrMaster;
use App\Modules\HR\Models\EmploymentType;
use App\Modules\Organisation\Models\OrgModel;
use App\Modules\Overtime\Actions\SaveOvertimeRule;
use App\Modules\Overtime\Models\OvertimeRule;

class OvertimeRuleMaster extends HrMaster
{
    public static function workspace(): array
    {
        return ['Leave & Overtime', 'hr-leave'];
    }

    public static function key(): string
    {
        return 'overtime-rules';
    }

    public static function routePrefix(): string
    {
        return 'overtime';
    }

    public static function model(): string
    {
        return OvertimeRule::class;
    }

    public static function title(): string
    {
        return 'Overtime Rules';
    }

    public static function noun(): string
    {
        return 'overtime rule';
    }

    public static function permission(): string
    {
        return 'overtime.rules';
    }

    public static function saveAction(): string
    {
        return SaveOvertimeRule::class;
    }

    public static function columns(): array
    {
        return ['code' => ['label' => 'Code', 'sort' => 'code'], 'name' => ['label' => 'Name', 'sort' => 'name'], 'category' => ['label' => 'Applies to', 'sort' => 'category'],
            'effective_from' => ['label' => 'From', 'sort' => 'effective_from'], 'multiplier' => ['label' => 'Rate multiplier']];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return match ($column) {
            'category' => OvertimeRule::CATEGORIES[$record->category] ?? $record->category,
            'effective_from' => $record->effective_from->format('j M Y'),
            'multiplier' => $record->multiplier === null ? 'Not confirmed' : '× '.$record->multiplier,
            default => parent::cell($record, $column),
        };
    }

    public static function defaults(): array
    {
        return ['rounding_mode' => 'down', 'effective_from' => today()->toDateString()];
    }

    public static function fields(): array
    {
        $number = fn (string $name, string $label, ?string $hint = null) => ['name' => $name, 'label' => $label, 'type' => 'number', 'hint' => $hint];
        [$code, $name, $description] = parent::fields();

        return [
            $code, $name,
            ['name' => 'category', 'label' => 'Applies to', 'type' => 'select', 'required' => true],
            ['name' => 'effective_from', 'label' => 'Effective from', 'type' => 'date', 'required' => true, 'hint' => 'To change a policy, add a new rule with a later date.'],
            ['name' => 'division_id', 'label' => 'Only for division (optional)', 'type' => 'select'],
            ['name' => 'employment_type_id', 'label' => 'Only for employment type (optional)', 'type' => 'select'],
            $number('grace_minutes', 'Ignore up to minutes (optional)'),
            $number('minimum_minutes', 'Minimum minutes (optional)'),
            $number('rounding_minutes', 'Round to minutes (optional)'),
            ['name' => 'rounding_mode', 'label' => 'Rounding', 'type' => 'select', 'required' => true],
            $number('max_daily_minutes', 'Most minutes a day (optional)'),
            $number('multiplier', 'Rate multiplier (optional)', 'Leave empty until confirmed. Payroll will not pay overtime without it.'),
            $description,
        ];
    }

    public static function options(string $field, ?OrgModel $record = null): array
    {
        return match ($field) {
            'category' => OvertimeRule::CATEGORIES,
            'rounding_mode' => OvertimeRule::ROUNDING,
            'division_id' => static::divisionOptions(),
            'employment_type_id' => EmploymentType::query()->orderBy('name')->pluck('name', 'id')->all(),
            default => [],
        };
    }
}
