<?php

namespace App\Modules\Organisation\Masters;

use App\Modules\Organisation\Actions\SaveCostCentre;
use App\Modules\Organisation\Models\CostCentre;
use App\Modules\Organisation\Models\OrgModel;

class CostCentreMaster extends Master
{
    public static function key(): string
    {
        return 'cost-centres';
    }

    public static function model(): string
    {
        return CostCentre::class;
    }

    public static function permission(): string
    {
        return 'org.cost-centres';
    }

    public static function title(): string
    {
        return 'Cost Centres';
    }

    public static function noun(): string
    {
        return 'cost centre';
    }

    public static function saveAction(): string
    {
        return SaveCostCentre::class;
    }

    public static function hierarchical(): bool
    {
        return true;
    }

    public static function with(): array
    {
        return ['division', 'parent'];
    }

    public static function columns(): array
    {
        return [
            'code' => ['label' => 'Code', 'sort' => 'code'],
            'name' => ['label' => 'Name', 'sort' => 'name'],
            'type' => ['label' => 'Type', 'sort' => 'is_group'],
            'parent' => ['label' => 'Parent'],
            'division' => ['label' => 'Division'],
        ];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return match ($column) {
            'type' => $record->is_group ? 'Group' : 'Posting',
            'parent' => $record->parent?->name ?? '—',
            'division' => $record->division?->name ?? '—',
            default => (string) $record->{$column},
        };
    }

    public static function filters(): array
    {
        return [
            'division' => ['label' => 'All divisions', 'options' => static::divisionOptions(), 'column' => 'division_id'],
            'type' => ['label' => 'All types', 'options' => ['1' => 'Group', '0' => 'Posting'], 'column' => 'is_group'],
        ];
    }

    public static function defaults(): array
    {
        return ['is_group' => false];
    }

    public static function options(string $field, ?OrgModel $record = null): array
    {
        return match ($field) {
            'division_id' => static::divisionOptions(),
            'parent_id' => static::inScope(CostCentre::query()->active())->where('is_group', true)
                ->when($record, fn ($q) => $q->whereKeyNot($record->id)->whereNotIn('id', $record->descendantIds()))
                ->orderBy('name')->pluck('name', 'id')->all(),
            default => [],
        };
    }

    public static function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Cost centre code', 'type' => 'text', 'required' => true],
            ['name' => 'name', 'label' => 'Cost centre name', 'type' => 'text', 'required' => true],
            ['name' => 'parent_id', 'label' => 'Parent group (optional)', 'type' => 'select', 'hint' => 'Only group cost centres can have children.'],
            ['name' => 'division_id', 'label' => 'Business division (optional)', 'type' => 'select', 'hint' => 'Children inherit the parent\'s division when left blank.'],
            ['name' => 'is_group', 'label' => 'Group cost centre (organises the tree; never receives postings)', 'type' => 'checkbox', 'wide' => true],
            ['name' => 'description', 'label' => 'Description (optional)', 'type' => 'textarea', 'wide' => true],
        ];
    }
}
