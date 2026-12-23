<?php

namespace App\Modules\Organisation\Masters;

use App\Modules\Organisation\Actions\SaveLocation;
use App\Modules\Organisation\Models\Location;
use App\Modules\Organisation\Models\OrgModel;

class LocationMaster extends Master
{
    public static function key(): string
    {
        return 'locations';
    }

    public static function model(): string
    {
        return Location::class;
    }

    public static function permission(): string
    {
        return 'org.locations';
    }

    public static function title(): string
    {
        return 'Factory Locations';
    }

    public static function noun(): string
    {
        return 'location';
    }

    public static function saveAction(): string
    {
        return SaveLocation::class;
    }

    public static function columns(): array
    {
        return [
            'code' => ['label' => 'Code', 'sort' => 'code'],
            'name' => ['label' => 'Name', 'sort' => 'name'],
            'type' => ['label' => 'Type', 'sort' => 'type'],
            'phone' => ['label' => 'Telephone'],
            'country' => ['label' => 'Country', 'sort' => 'country'],
        ];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return match ($column) {
            'type' => config('tex.org.location_types')[$record->type] ?? $record->type,
            default => (string) ($record->{$column} ?? '—'),
        };
    }

    public static function filters(): array
    {
        return ['type' => ['label' => 'All types', 'options' => config('tex.org.location_types'), 'column' => 'type']];
    }

    public static function defaults(): array
    {
        return ['type' => 'factory', 'country' => 'Sri Lanka'];
    }

    public static function options(string $field, ?OrgModel $record = null): array
    {
        return $field === 'type' ? config('tex.org.location_types') : [];
    }

    public static function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Location code', 'type' => 'text', 'required' => true, 'hint' => 'Short unique code, e.g. MAIN.'],
            ['name' => 'name', 'label' => 'Location name', 'type' => 'text', 'required' => true],
            ['name' => 'type', 'label' => 'Location type', 'type' => 'select', 'required' => true],
            ['name' => 'country', 'label' => 'Country (optional)', 'type' => 'text'],
            ['name' => 'phone', 'label' => 'Telephone (optional)', 'type' => 'text'],
            ['name' => 'email', 'label' => 'Email (optional)', 'type' => 'text'],
            ['name' => 'address', 'label' => 'Address (optional)', 'type' => 'textarea', 'wide' => true],
            ['name' => 'description', 'label' => 'Description (optional)', 'type' => 'textarea', 'wide' => true],
        ];
    }
}
