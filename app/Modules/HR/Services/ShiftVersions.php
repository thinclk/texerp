<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\RosterEntry;
use App\Modules\HR\Models\ShiftAssignment;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Models\WorkingCalendarVersion;
use App\Modules\HR\Models\WorkingTimeRule;

/** Keeps the dated snapshots of shift types that schedules are resolved from. */
class ShiftVersions
{
    private const EPOCH = '1970-01-01';

    /**
     * Records the shift's current definition. While no earlier day has used the shift, it simply replaces the
     * definition; afterwards the change applies from today and earlier days keep the old one.
     */
    public function record(ShiftType $type): void
    {
        $type = ShiftType::query()->with(['rule', 'breaks'])->findOrFail($type->id);
        $rule = $type->rule;
        $snapshot = [
            'code' => $type->code, 'name' => $type->name,
            'start_time' => substr($type->start_time, 0, 5), 'end_time' => substr($type->end_time, 0, 5),
            'expected_ordinary_minutes' => $type->expected_ordinary_minutes,
            'breaks' => $type->breaks->where('is_active', true)->map(fn ($b) => [
                'name' => $b->name, 'duration_minutes' => $b->duration_minutes, 'is_paid' => $b->is_paid,
                'start_time' => $b->start_time ? substr($b->start_time, 0, 5) : null, 'end_time' => $b->end_time ? substr($b->end_time, 0, 5) : null,
            ])->values()->all(),
            'rule' => $rule->only(['code', 'name', 'punch_method', 'hours_method', ...WorkingTimeRule::MINUTE_FIELDS, ...WorkingTimeRule::FLAGS]),
        ];

        if (! $this->usedBeforeToday($type->id)) {
            $type->versions()->delete();
            $type->versions()->create(['effective_from' => self::EPOCH, 'snapshot' => $snapshot]);

            return;
        }
        $latest = $type->versions()->get()->last();
        if ($latest && $latest->snapshot == $snapshot) {
            return;
        }
        $version = $type->versions()->whereDate('effective_from', today())->first() ?? $type->versions()->make(['effective_from' => today()]);
        $version->fill(['snapshot' => $snapshot])->save();
    }

    private function usedBeforeToday(int $id): bool
    {
        return ShiftAssignment::query()->active()->where('shift_type_id', $id)->whereDate('effective_from', '<', today())->exists()
            || RosterEntry::query()->active()->where('shift_type_id', $id)->whereDate('date', '<', today())->exists()
            || WorkingCalendarVersion::query()->where('default_shift_type_id', $id)->whereDate('effective_from', '<', today())->exists();
    }
}
