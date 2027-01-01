<?php

namespace App\Modules\HR\Masters;

use App\Modules\HR\Actions\SaveSalaryComponent;
use App\Modules\HR\Models\SalaryComponent;
use App\Modules\Organisation\Models\OrgModel;

class SalaryComponentMaster extends HrMaster
{
    private const CLASSES = [SalaryComponent::EARNING => 'Earning', SalaryComponent::DEDUCTION => 'Deduction', SalaryComponent::EMPLOYER => 'Employer contribution', SalaryComponent::INFORMATION => 'Information only'];

    public static function key(): string
    {
        return 'salary-components';
    }

    public static function model(): string
    {
        return SalaryComponent::class;
    }

    public static function title(): string
    {
        return 'Salary Components';
    }

    public static function noun(): string
    {
        return 'salary component';
    }

    public static function saveAction(): string
    {
        return SaveSalaryComponent::class;
    }

    public static function columns(): array
    {
        return ['code' => ['label' => 'Code', 'sort' => 'code'], 'name' => ['label' => 'Name', 'sort' => 'name'], 'classification' => ['label' => 'Type', 'sort' => 'classification'], 'description' => ['label' => 'Description']];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return $column === 'classification' ? (self::CLASSES[$record->classification] ?? $record->classification) : parent::cell($record, $column);
    }

    public static function fields(): array
    {
        $fields = parent::fields();
        array_splice($fields, 2, 0, [['name' => 'classification', 'label' => 'Type', 'type' => 'select', 'required' => true]]);
        $fields[] = ['name' => 'prorate', 'label' => 'Reduce a fixed amount for part periods', 'type' => 'checkbox', 'default' => true];

        return $fields;
    }

    public static function options(string $field, ?OrgModel $record = null): array
    {
        return $field === 'classification' ? self::CLASSES : [];
    }

    public static function filters(): array
    {
        return ['classification' => ['label' => 'All types', 'options' => self::CLASSES, 'column' => 'classification']];
    }
}
