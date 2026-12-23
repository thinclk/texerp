<?php

namespace App\Modules\Organisation\Masters;

use App\Modules\Organisation\Actions\SaveBusinessDivision;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\OrgModel;

class DivisionMaster extends Master
{
    public static function key(): string
    {
        return 'divisions';
    }

    public static function model(): string
    {
        return BusinessDivision::class;
    }

    public static function permission(): string
    {
        return 'org.divisions';
    }

    public static function title(): string
    {
        return 'Business Divisions';
    }

    public static function noun(): string
    {
        return 'division';
    }

    public static function saveAction(): string
    {
        return SaveBusinessDivision::class;
    }

    public static function columns(): array
    {
        return [
            'code' => ['label' => 'Code', 'sort' => 'code'],
            'name' => ['label' => 'Name', 'sort' => 'name'],
            'classification' => ['label' => 'Classification', 'sort' => 'classification'],
        ];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return $column === 'classification'
            ? (config('tex.org.division_classifications')[$record->classification] ?? $record->classification)
            : (string) $record->{$column};
    }

    public static function filters(): array
    {
        return ['classification' => ['label' => 'All classifications', 'options' => config('tex.org.division_classifications'), 'column' => 'classification']];
    }

    public static function defaults(): array
    {
        return ['classification' => 'manufacturing'];
    }

    public static function options(string $field, ?OrgModel $record = null): array
    {
        return $field === 'classification' ? config('tex.org.division_classifications') : [];
    }

    public static function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Division code', 'type' => 'text', 'required' => true, 'hint' => 'Short unique code, e.g. KNIT.'],
            ['name' => 'name', 'label' => 'Division name', 'type' => 'text', 'required' => true],
            ['name' => 'classification', 'label' => 'Classification', 'type' => 'select', 'required' => true, 'hint' => 'Manufacturing divisions are tracked independently; Shared holds common costs and services.'],
            ['name' => 'description', 'label' => 'Description (optional)', 'type' => 'textarea', 'wide' => true],
        ];
    }
}
