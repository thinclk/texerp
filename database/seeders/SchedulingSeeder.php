<?php

namespace Database\Seeders;

use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Models\WorkingCalendar;
use App\Modules\HR\Models\WorkingTimeRule;
use App\Modules\HR\Services\ShiftVersions;
use App\Modules\Organisation\Services\CompanySettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The confirmed Bluetex shifts, their working-time rules, the daytime paid breaks and the standard calendar.
 * Only missing records are created; edited configuration is never touched. Unconfirmed values (break times,
 * ordinary hours, thresholds, punch method) stay empty. No holidays, assignments or rosters are seeded.
 */
class SchedulingSeeder extends Seeder
{
    /** code => [name, start, end, late grace, early grace, seeds daytime breaks] */
    private const SHIFTS = [
        'GENERAL' => ['General Shift', '08:00', '18:00', 10, 5, true],
        'DAY' => ['Day Shift', '08:00', '18:00', 10, 10, true],
        'NIGHT' => ['Night Shift', '20:00', '08:00', 10, 10, false],
    ];

    private const BREAKS = [[1, 'Morning tea', 15], [2, 'Lunch', 30], [3, 'Evening tea', 15]];

    public function run(): void
    {
        $company = app(CompanySettings::class)->requireCurrent();

        DB::transaction(function () use ($company) {
            foreach (self::SHIFTS as $code => [$name, $start, $end, $late, $early, $daytime]) {
                $rule = WorkingTimeRule::firstOrCreate(['code' => $code], [
                    'name' => "{$name} rule", 'late_entry_grace_minutes' => $late, 'early_exit_grace_minutes' => $early,
                    'check_in_window_minutes' => 60, 'check_out_window_minutes' => 120, 'is_active' => true,
                ]);
                $shift = ShiftType::firstOrCreate(['code' => $code], ['name' => $name, 'start_time' => $start, 'end_time' => $end, 'working_time_rule_id' => $rule->id, 'is_active' => true]);
                if (! $shift->wasRecentlyCreated) {
                    continue;
                }
                foreach ($daytime ? self::BREAKS : [] as [$sequence, $break, $minutes]) {
                    $shift->breaks()->create(['name' => $break, 'sequence' => $sequence, 'duration_minutes' => $minutes, 'is_paid' => true, 'is_active' => true]);
                }
                app(ShiftVersions::class)->record($shift);
            }

            $calendar = WorkingCalendar::firstOrCreate(['code' => 'STANDARD'], ['company_id' => $company->id, 'name' => 'Bluetex standard (Monday to Saturday)', 'is_active' => true]);
            if ($calendar->wasRecentlyCreated) {
                if (! WorkingCalendar::query()->where('is_default', true)->exists()) {
                    $calendar->forceFill(['is_default' => true])->save();
                }
                $calendar->versions()->create(['effective_from' => '1970-01-01', 'working_days' => [1, 2, 3, 4, 5, 6]]);
            }
        });
    }
}
