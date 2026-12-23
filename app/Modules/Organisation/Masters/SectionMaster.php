<?php

namespace App\Modules\Organisation\Masters;

use App\Modules\Organisation\Actions\SaveOperationalSection;
use App\Modules\Organisation\Models\Location;
use App\Modules\Organisation\Models\OperationalSection;
use App\Modules\Organisation\Models\OrgModel;

class SectionMaster extends Master
{
    public static function key(): string
    {
        return 'sections';
    }

    public static function model(): string
    {
        return OperationalSection::class;
    }

    public static function permission(): string
    {
        return 'org.sections';
    }

    public static function title(): string
    {
        return 'Operational Sections';
    }

    public static function noun(): string
    {
        return 'section';
    }

    public static function saveAction(): string
    {
        return SaveOperationalSection::class;
    }

    public static function hierarchical(): bool
    {
        return true;
    }

    public static function with(): array
    {
        return ['location', 'division', 'parent'];
    }

    public static function columns(): array
    {
        return [
            'code' => ['label' => 'Code', 'sort' => 'code'],
            'name' => ['label' => 'Name', 'sort' => 'name'],
            'location' => ['label' => 'Location'],
            'division' => ['label' => 'Division'],
            'parent' => ['label' => 'Parent'],
        ];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return match ($column) {
            'location' => $record->location?->name ?? '—',
            'division' => $record->division?->name ?? '—',
            'parent' => $record->parent?->name ?? '—',
            default => (string) $record->{$column},
        };
    }

    public static function filters(): array
    {
        return [
            'division' => ['label' => 'All divisions', 'options' => static::divisionOptions(), 'column' => 'division_id'],
            'location' => ['label' => 'All locations', 'options' => Location::query()->active()->orderBy('name')->pluck('name', 'id')->all(), 'column' => 'location_id'],
        ];
    }

    public static function options(string $field, ?OrgModel $record = null): array
    {
        return match ($field) {
            'location_id' => Location::query()->active()->orderBy('name')->pluck('name', 'id')->all(),
            'division_id' => static::divisionOptions(),
            'parent_id' => static::inScope(OperationalSection::query()->active())
                ->when($record, fn ($q) => $q->whereKeyNot($record->id)->whereNotIn('id', $record->descendantIds()))
                ->orderBy('name')->pluck('name', 'id')->all(),
            default => [],
        };
    }

    public static function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Section code', 'type' => 'text', 'required' => true],
            ['name' => 'name', 'label' => 'Section name', 'type' => 'text', 'required' => true],
            ['name' => 'location_id', 'label' => 'Factory location', 'type' => 'select', 'required' => true],
            ['name' => 'division_id', 'label' => 'Business division', 'type' => 'select', 'required' => true],
            ['name' => 'parent_id', 'label' => 'Parent section (optional)', 'type' => 'select', 'hint' => 'A sub-section must share its parent\'s location and division.'],
            ['name' => 'description', 'label' => 'Description (optional)', 'type' => 'textarea', 'wide' => true],
        ];
    }
}
