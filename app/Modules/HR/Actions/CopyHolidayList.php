<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\HR\Models\HolidayList;
use App\Modules\HR\Models\WorkingCalendar;
use Illuminate\Support\Facades\DB;

/**
 * Starts the list of a new period: the configuration is carried over and weekly offs are generated from the
 * default calendar. Holidays are NOT copied, because their dates move from year to year.
 */
class CopyHolidayList
{
    public function __construct(private readonly SaveHolidayList $save, private readonly GenerateWeeklyOffs $weekly) {}

    public function execute(User $actor, HolidayList $source, array $input): HolidayList
    {
        return DB::transaction(function () use ($actor, $source, $input) {
            /** @var HolidayList $list */
            $list = $this->save->execute($actor, $input + ['description' => $source->description]);
            $calendar = WorkingCalendar::query()->where('is_default', true)->first();
            if ($calendar) {
                $this->weekly->execute($actor, $list, $calendar);
            }

            return $list;
        });
    }
}
