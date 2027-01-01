<?php

namespace App\Modules\Overtime\Services;

use App\Modules\Attendance\Models\Record;
use App\Modules\Overtime\Models\OvertimeRule;
use Illuminate\Support\Collection;

/** What a processed day offers as extra time, and which dated rule applies to it. */
class OvertimeRules
{
    /** @return array<string, int> category => detected minutes */
    public function detected(Record $record): array
    {
        if ($record->processing_status !== 'processed') {
            return [];
        }
        $offDay = in_array($record->classification, ['holiday_worked', 'unscheduled_work'], true) && $record->schedule_status !== 'unassigned';
        if ($offDay) {
            $category = $record->schedule_status === 'rest_day' ? 'rest_day' : 'holiday';

            return array_filter([$category => (int) ($record->ot_holiday_minutes ?: $record->adjusted_minutes)]);
        }

        return array_filter(['before_shift' => (int) $record->ot_before_minutes, 'after_shift' => (int) $record->ot_after_minutes]);
    }

    /** @param  Collection<int, OvertimeRule>  $rules  active rules; the most specific, then the latest, wins */
    public function ruleFor(Collection $rules, Record $record, string $category): ?OvertimeRule
    {
        $division = $record->work_division_id ?? $record->division_id;
        $type = $record->employee->employment_type_id;

        return $rules->filter(fn (OvertimeRule $r) => $r->category === $category && $r->effective_from->lte($record->date)
            && ($r->division_id === null || (int) $r->division_id === (int) $division)
            && ($r->employment_type_id === null || (int) $r->employment_type_id === (int) $type))
            ->sortBy(fn (OvertimeRule $r) => [($r->division_id ? 2 : 0) + ($r->employment_type_id ? 1 : 0), $r->effective_from->timestamp, $r->id])
            ->last();
    }
}
