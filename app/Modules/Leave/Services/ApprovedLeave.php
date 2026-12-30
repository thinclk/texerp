<?php

namespace App\Modules\Leave\Services;

use App\Modules\Attendance\Support\LeaveSource;
use App\Modules\Leave\Models\LeaveDay;

/** Approved leave as Attendance sees it. An unconfirmed pay treatment counts as unpaid here and blocks payroll. */
class ApprovedLeave implements LeaveSource
{
    public function between(array $employeeIds, string $from, string $to): array
    {
        $out = [];
        $days = LeaveDay::query()->with('request.type:id,code')->whereIn('employee_id', $employeeIds)->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->whereHas('request', fn ($q) => $q->where('status', 'approved'))->orderBy('id')->get();
        foreach ($days as $day) {
            $out[$day->employee_id][$day->date->toDateString()][] = [
                'portion' => $day->portion, 'half' => $day->half, 'paid' => (float) ($day->paid_share ?? 0), 'type' => $day->request->type->code,
            ];
        }

        return $out;
    }
}
