<?php

namespace App\Modules\Organisation\Masters;

use App\Modules\Organisation\Actions\SaveDepartment;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\OrgModel;

class DepartmentMaster extends Master
{
    public static function key(): string
    {
        return 'departments';
    }

    public static function model(): string
    {
        return Department::class;
    }

    public static function permission(): string
    {
        return 'org.departments';
    }

    public static function title(): string
    {
        return 'Departments';
    }

    public static function noun(): string
    {
        return 'department';
    }

    public static function saveAction(): string
    {
        return SaveDepartment::class;
    }

    public static function hierarchical(): bool
    {
        return true;
    }

    public static function with(): array
    {
        return ['division', 'parent'];
    }

    public static function searchColumns(): array
    {
        return ['code', 'name', 'legacy_identifier'];
    }

    public static function columns(): array
    {
        return [
            'code' => ['label' => 'Code', 'sort' => 'code'],
            'name' => ['label' => 'Name', 'sort' => 'name'],
            'parent' => ['label' => 'Parent'],
            'division' => ['label' => 'Division'],
            'legacy_identifier' => ['label' => 'Legacy ID'],
        ];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return match ($column) {
            'parent' => $record->parent?->name ?? '—',
            'division' => $record->division?->name ?? 'Shared',
            default => (string) ($record->{$column} ?? '—'),
        };
    }

    public static function filters(): array
    {
        return ['division' => ['label' => 'All divisions', 'options' => static::divisionOptions(), 'column' => 'division_id']];
    }

    public static function options(string $field, ?OrgModel $record = null): array
    {
        return match ($field) {
            'division_id' => static::divisionOptions(),
            'parent_id' => static::inScope(Department::query()->active())
                ->when($record, fn ($q) => $q->whereKeyNot($record->id)->whereNotIn('id', $record->descendantIds()))
                ->orderBy('name')->pluck('name', 'id')->all(),
            default => [],
        };
    }

    public static function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Department code', 'type' => 'text', 'required' => true],
            ['name' => 'name', 'label' => 'Department name', 'type' => 'text', 'required' => true],
            ['name' => 'parent_id', 'label' => 'Parent department (optional)', 'type' => 'select'],
            ['name' => 'division_id', 'label' => 'Business division (optional)', 'type' => 'select', 'hint' => 'Leave blank for a shared department that serves every division. Sub-departments inherit the parent\'s division.'],
            ['name' => 'legacy_identifier', 'label' => 'Legacy identifier (optional)', 'type' => 'text', 'hint' => 'The ERPNext name, kept for data migration.'],
            ['name' => 'description', 'label' => 'Description (optional)', 'type' => 'textarea', 'wide' => true],
        ];
    }
}
