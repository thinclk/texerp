<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\Device;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\DeviceId;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Maps an employee to the identifier a particular device uses for them. */
class SaveDeviceMapping
{
    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access) {}

    public function execute(User $actor, Device $device, array $input): DeviceId
    {
        Gate::forUser($actor)->authorize('map', $device);
        $v = Validator::make(array_map(fn ($x) => is_string($x) && trim($x) === '' ? null : (is_string($x) ? trim($x) : $x), $input), [
            'employee_id' => ['required', 'integer'],
            'identifier' => ['required', 'string', 'max:60'],
            'is_primary' => ['sometimes', 'boolean'],
            'effective_from' => ['nullable', 'date'],
        ], [], ['employee_id' => 'employee'])->validate();

        $employee = Employee::query()->findOrFail($v['employee_id']);
        $this->access->ensure($actor, 'attendance.devices.map', $employee);

        return DB::transaction(function () use ($actor, $device, $employee, $v) {
            $active = DeviceId::query()->where('device_label', $device->code)->where('is_active', true);
            if ((clone $active)->where('identifier', $v['identifier'])->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['identifier' => 'That identifier is already mapped on this device. End the other mapping first.']);
            }
            if ((clone $active)->where('employee_id', $employee->id)->exists()) {
                throw ValidationException::withMessages(['employee_id' => 'This employee already has an active identifier on this device. End it first.']);
            }
            $mapping = DeviceId::query()->create([
                'employee_id' => $employee->id, 'attendance_device_id' => $device->id, 'device_label' => $device->code,
                'identifier' => $v['identifier'], 'is_primary' => $v['is_primary'] ?? false, 'is_active' => true, 'effective_from' => $v['effective_from'] ?? null,
            ]);
            $this->audit->record('attendance.mapping.added', $device, null, ['employee' => $employee->employee_code], $actor, $device->label());

            return $mapping;
        });
    }
}
