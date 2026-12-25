<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\Device;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\DeviceId;
use App\Modules\HR\Services\EmployeeAccess;
use Illuminate\Support\Facades\Gate;

/** Ends a mapping today. The row is kept as history and still explains check-ins dated up to today. */
class EndDeviceMapping
{
    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access) {}

    public function execute(User $actor, Device $device, DeviceId $mapping): void
    {
        Gate::forUser($actor)->authorize('map', $device);
        abort_unless((int) $mapping->attendance_device_id === $device->id, 404);
        $this->access->ensure($actor, 'attendance.devices.map', $mapping->employee);
        if (! $mapping->is_active) {
            return;
        }
        $mapping->update(['is_active' => false, 'effective_to' => today()]);
        $this->audit->record('attendance.mapping.ended', $device, null, ['employee' => $mapping->employee->employee_code], $actor, $device->label());
    }
}
