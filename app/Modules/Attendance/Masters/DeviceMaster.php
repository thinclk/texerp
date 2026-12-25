<?php

namespace App\Modules\Attendance\Masters;

use App\Modules\Attendance\Actions\SaveDevice;
use App\Modules\Attendance\Models\Device;
use App\Modules\HR\Masters\HrMaster;
use App\Modules\HR\Support\PickLists;
use App\Modules\Organisation\Models\OrgModel;

class DeviceMaster extends HrMaster
{
    public static function workspace(): array
    {
        return ['Shifts & Attendance', 'hr-time'];
    }

    public static function key(): string
    {
        return 'devices';
    }

    public static function routePrefix(): string
    {
        return 'attendance';
    }

    public static function model(): string
    {
        return Device::class;
    }

    public static function title(): string
    {
        return 'Attendance Devices';
    }

    public static function noun(): string
    {
        return 'attendance device';
    }

    public static function permission(): string
    {
        return 'attendance.devices';
    }

    public static function saveAction(): string
    {
        return SaveDevice::class;
    }

    public static function columns(): array
    {
        return ['code' => ['label' => 'Code', 'sort' => 'code'], 'name' => ['label' => 'Name', 'sort' => 'name'], 'connection' => ['label' => 'Connection', 'sort' => 'connection_type'],
            'location' => ['label' => 'Location'], 'sync' => ['label' => 'Last synchronisation']];
    }

    public static function with(): array
    {
        return ['location'];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return match ($column) {
            'connection' => Device::CONNECTION_TYPES[$record->connection_type] ?? $record->connection_type,
            'location' => $record->location?->name ?? '—',
            'sync' => $record->last_synced_at?->format('j M Y H:i') ?? 'Never (no direct connection yet)',
            default => parent::cell($record, $column),
        };
    }

    public static function defaults(): array
    {
        return ['connection_type' => 'csv', 'timezone' => config('app.timezone')];
    }

    public static function fields(): array
    {
        [$code, $name] = parent::fields();

        return [
            $code, $name,
            ['name' => 'connection_type', 'label' => 'Connection type', 'type' => 'select', 'required' => true],
            ['name' => 'timezone', 'label' => 'Device time zone', 'type' => 'text', 'required' => true, 'hint' => 'For example Asia/Colombo.'],
            ['name' => 'manufacturer', 'label' => 'Manufacturer (optional)', 'type' => 'text'],
            ['name' => 'model', 'label' => 'Model (optional)', 'type' => 'text'],
            ['name' => 'serial_number', 'label' => 'Serial number (optional)', 'type' => 'text'],
            ['name' => 'location_id', 'label' => 'Factory / location (optional)', 'type' => 'select'],
            ['name' => 'section_id', 'label' => 'Operational section (optional)', 'type' => 'select'],
            ['name' => 'host', 'label' => 'IP address or hostname (optional)', 'type' => 'text', 'hint' => 'Recorded only. Nothing connects to the device yet.'],
            ['name' => 'port', 'label' => 'Port (optional)', 'type' => 'number'],
            ['name' => 'description', 'label' => 'Notes (optional)', 'type' => 'textarea', 'wide' => true],
        ];
    }

    public static function options(string $field, ?OrgModel $record = null): array
    {
        return match ($field) {
            'connection_type' => Device::CONNECTION_TYPES,
            'location_id' => PickLists::locations($record?->location_id),
            'section_id' => auth()->user() ? PickLists::sections(auth()->user(), include: $record?->section_id) : [],
            default => [],
        };
    }

    public static function panel(): ?string
    {
        return 'attendance.device-mappings';
    }
}
