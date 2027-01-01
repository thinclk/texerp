<?php

namespace App\Modules\Leave\Services;

use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\ScheduleResolver;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Which days of a period consume leave, based on the planned schedule. */
class LeaveDayCalculator
{
    public function __construct(private readonly ScheduleResolver $schedules) {}

    /** @return Collection<string, float> date => portion of a day */
    public function days(Employee $employee, string $from, string $to, ?string $half, bool $countOffDays): Collection
    {
        $resolved = $this->schedules->resolveRange(collect([$employee]), $from, $to)[$employee->id];
        $days = [];
        foreach ($resolved as $date => $s) {
            if ($s->status === 'not_employed') {
                throw ValidationException::withMessages(['from_date' => "The employee is not employed on {$date}."]);
            }
            $off = $s->status === 'rest_day' || ($s->holidayType !== null && ! $s->isHolidayWork());
            if (! $off || $countOffDays) {
                $days[$date] = $half ? 0.5 : 1.0;
            }
        }

        return collect($days);
    }
}
