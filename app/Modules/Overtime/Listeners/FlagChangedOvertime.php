<?php

namespace App\Modules\Overtime\Listeners;

use App\Modules\Attendance\Events\AttendanceRecordRevised;
use App\Modules\Overtime\Models\OvertimeClaim;
use App\Modules\Overtime\Services\OvertimeRules;

/** When attendance changes under a claim somebody already acted on, the claim must be reviewed again. */
class FlagChangedOvertime
{
    public function __construct(private readonly OvertimeRules $rules) {}

    public function handle(AttendanceRecordRevised $event): void
    {
        $claims = OvertimeClaim::query()->where('record_id', $event->record->id)->whereIn('status', ['reviewed', 'submitted', 'approved'])->get();
        if ($claims->isEmpty()) {
            return;
        }
        $detected = $this->rules->detected($event->record);
        foreach ($claims as $claim) {
            if (($detected[$claim->category] ?? 0) !== $claim->detected_minutes && ! $claim->needs_review) {
                $claim->update(['needs_review' => true]);
                $claim->events()->create(['event' => 'attendance_changed', 'minutes' => $detected[$claim->category] ?? 0]);
            }
        }
    }
}
