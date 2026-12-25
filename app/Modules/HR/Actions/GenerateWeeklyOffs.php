<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\HR\Models\HolidayList;
use App\Modules\HR\Models\WorkingCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Adds "Weekly off" entries for the calendar's non-working weekdays, from today onwards, skipping dates already listed. */
class GenerateWeeklyOffs
{
    public function __construct(private readonly SaveHoliday $save) {}

    public function execute(User $actor, HolidayList $list, WorkingCalendar $calendar): int
    {
        Gate::forUser($actor)->authorize('update', $list);
        $days = $calendar->load('versions')->workingDays();
        $taken = $list->holidays()->get()->map(fn ($h) => $h->date->toDateString())->flip();
        $start = CarbonImmutable::parse($list->starts_on->toDateString())->max(CarbonImmutable::today());
        $end = CarbonImmutable::parse($list->ends_on->toDateString());

        return DB::transaction(function () use ($actor, $list, $days, $taken, $start, $end) {
            $added = 0;
            for ($day = $start; $day <= $end; $day = $day->addDay()) {
                if (! in_array($day->dayOfWeekIso, $days, true) && ! $taken->has($day->toDateString())) {
                    $this->save->execute($actor, $list, ['date' => $day->toDateString(), 'type' => 'weekly_off', 'description' => $day->format('l')]);
                    $added++;
                }
            }

            return $added;
        });
    }
}
