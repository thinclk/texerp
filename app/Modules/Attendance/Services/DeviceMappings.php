<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\Device;
use App\Modules\HR\Models\DeviceId;
use Illuminate\Support\Collection;

/**
 * Which employee does an identifier belong to? Only explicit mappings count; an employee number, code or id is
 * never assumed to equal a device identifier. Order: a mapping made for that device, then a general identifier
 * labelled with the device code, then a general identifier labelled "default". Ambiguity = unmatched.
 */
class DeviceMappings
{
    /** @var array<string, Collection<int, DeviceId>> */
    private array $memo = [];

    /** @var array<int, ?string> */
    private array $codes = [];

    public function employeeFor(string $identifier, ?int $deviceId, string $date): ?int
    {
        $rows = $this->memo[$identifier] ??= DeviceId::query()->where('identifier', $identifier)->get();
        // An ended mapping still explains events dated inside the period it was valid for.
        $rows = $rows->filter(fn (DeviceId $m) => ($m->is_active || $m->effective_to !== null)
            && ($m->effective_from === null || $m->effective_from->toDateString() <= $date)
            && ($m->effective_to === null || $m->effective_to->toDateString() >= $date));
        $code = $deviceId ? ($this->codes[$deviceId] ??= Device::query()->whereKey($deviceId)->value('code')) : null;

        $tiers = [
            fn (DeviceId $m) => $deviceId !== null && (int) $m->attendance_device_id === $deviceId,
            fn (DeviceId $m) => $m->attendance_device_id === null && $code !== null && strcasecmp($m->device_label, $code) === 0,
            fn (DeviceId $m) => $m->attendance_device_id === null && strcasecmp($m->device_label, 'default') === 0,
        ];
        foreach ($tiers as $tier) {
            $employees = $rows->filter($tier)->pluck('employee_id')->unique();
            if ($employees->isNotEmpty()) {
                return $employees->count() === 1 ? (int) $employees->first() : null;
            }
        }

        return null;
    }

    public function forget(): void
    {
        $this->memo = $this->codes = [];
    }
}
