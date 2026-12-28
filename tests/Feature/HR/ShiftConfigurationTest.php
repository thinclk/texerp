<?php

namespace Tests\Feature\HR;

use App\Modules\Core\Exceptions\DomainException;
use App\Modules\HR\Actions\AddHolidays;
use App\Modules\HR\Actions\CopyHolidayList;
use App\Modules\HR\Actions\GenerateWeeklyOffs;
use App\Modules\HR\Actions\RemoveHoliday;
use App\Modules\HR\Actions\SaveHoliday;
use App\Modules\HR\Actions\SaveShiftBreaks;
use App\Modules\HR\Actions\SaveShiftType;
use App\Modules\HR\Actions\SaveWorkingCalendar;
use App\Modules\HR\Actions\SaveWorkingTimeRule;
use App\Modules\HR\Models\Holiday;
use App\Modules\HR\Models\ShiftAssignment;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Models\ShiftTypeBreak;
use App\Modules\HR\Models\WorkingCalendar;
use App\Modules\HR\Models\WorkingTimeRule;
use App\Modules\HR\Support\ShiftMath;
use App\Modules\Organisation\Actions\SetMasterActive;
use Database\Seeders\SchedulingSeeder;
use Illuminate\Auth\Access\AuthorizationException;

class ShiftConfigurationTest extends SchedulingTestCase
{
    public function test_day_and_overnight_durations(): void
    {
        $this->assertSame(600, $this->shift('DAY')->grossMinutes());
        $this->assertFalse($this->shift('DAY')->isOvernight());
        $this->assertSame(720, $this->shift('NIGHT')->grossMinutes());
        $this->assertTrue($this->shift('NIGHT')->isOvernight());
    }

    public function test_the_confirmed_defaults_are_seeded_and_unconfirmed_values_left_empty(): void
    {
        $general = $this->shift('GENERAL');
        $this->assertSame([10, 5, 60, 120], [$general->rule->late_entry_grace_minutes, $general->rule->early_exit_grace_minutes, $general->rule->check_in_window_minutes, $general->rule->check_out_window_minutes]);
        $this->assertSame(10, $this->shift('DAY')->rule->early_exit_grace_minutes);
        $this->assertNull($general->rule->expected_ordinary_minutes);
        $this->assertNull($general->rule->punch_method);
        $this->assertSame([15, 30, 15], $general->breaks()->pluck('duration_minutes')->all());
        $this->assertSame(0, $this->shift('NIGHT')->breaks()->count());
        $this->assertSame([1, 2, 3, 4, 5, 6], $this->calendar()->workingDays());
        $this->assertTrue($this->calendar()->is_default);
        $this->assertSame(0, Holiday::count() + ShiftAssignment::count());
    }

    public function test_seeding_again_changes_nothing_and_keeps_edits(): void
    {
        $this->shift('DAY')->update(['name' => 'Renamed by owner']);
        $counts = [ShiftType::count(), ShiftTypeBreak::count(), WorkingTimeRule::count(), WorkingCalendar::count()];
        (new SchedulingSeeder)->run();
        $this->assertSame($counts, [ShiftType::count(), ShiftTypeBreak::count(), WorkingTimeRule::count(), WorkingCalendar::count()]);
        $this->assertSame('Renamed by owner', $this->shift('DAY')->name);
    }

    public function test_paid_breaks_are_not_subtracted_and_unpaid_ones_are(): void
    {
        $paid = ShiftMath::summary('08:00', '18:00', $this->shift('DAY')->breaks()->get()->toArray());
        $this->assertSame([600, 60, 60, 0, 540, 600], array_values($paid));
        $mixed = ShiftMath::summary('20:00', '08:00', [['duration_minutes' => 30, 'is_paid' => false], ['duration_minutes' => 15, 'is_paid' => true]]);
        $this->assertSame([720, 45, 15, 30, 675, 690], array_values($mixed));
    }

    public function test_duration_only_and_timed_breaks_are_validated(): void
    {
        $night = $this->shift('NIGHT');
        $break = fn (int $sequence, ?string $from, ?string $to, int $minutes = 30) => ['name' => "B{$sequence}", 'sequence' => $sequence, 'duration_minutes' => $minutes, 'start_time' => $from, 'end_time' => $to, 'is_paid' => true, 'is_active' => true];
        $save = app(SaveShiftBreaks::class);

        $save->execute($this->admin, $night, [$break(1, null, null), $break(2, '23:45', '00:15'), $break(3, '03:00', '03:30')]); // across midnight
        $this->assertSame(3, $night->breaks()->count());

        $this->assertInvalid('breaks', fn () => $save->execute($this->admin, $night, [$break(1, '23:45', '00:15'), $break(2, '00:00', '00:30')])); // overlap
        $this->assertInvalid('breaks', fn () => $save->execute($this->admin, $night, [$break(1, '10:00', '10:30')])); // outside the shift
        $this->assertInvalid('breaks', fn () => $save->execute($this->admin, $night, [$break(1, '22:00', null)]));
        $this->assertInvalid('breaks', fn () => $save->execute($this->admin, $night, [$break(1, '22:00', '23:00', 30)])); // duration mismatch
        $this->assertSame(3, $night->breaks()->count());
    }

    public function test_shift_types_validate_times_codes_and_references(): void
    {
        $save = app(SaveShiftType::class);
        $data = ['code' => 'LATE', 'name' => 'Late', 'start_time' => '12:00', 'end_time' => '22:00', 'working_time_rule_id' => $this->shift('DAY')->working_time_rule_id];
        $this->assertInvalid('end_time', fn () => $save->execute($this->admin, ['end_time' => '12:00'] + $data));
        $this->assertInvalid('code', fn () => $save->execute($this->admin, ['code' => 'DAY'] + $data));
        $this->assertInvalid('working_time_rule_id', fn () => $save->execute($this->admin, ['working_time_rule_id' => 999999] + $data));
        $late = $save->execute($this->admin, $data);
        $this->assertSame(1, $late->versions()->count());
        $this->assertInvalid('end_time', fn () => $save->execute($this->admin, ['code' => 'DAY', 'name' => 'Day Shift', 'start_time' => '08:00', 'end_time' => '08:30'] + $data, $this->shift('DAY'))); // breaks no longer fit
    }

    public function test_a_shift_in_use_cannot_be_deactivated_and_the_default_calendar_neither(): void
    {
        $this->assign($this->makeEmployee($this->admin));
        foreach ([$this->shift('DAY'), $this->calendar(), $this->shift('DAY')->rule] as $record) {
            try {
                app(SetMasterActive::class)->execute($this->admin, $record, false);
                $this->fail('deactivation should be refused');
            } catch (DomainException) {
                $this->assertTrue($record->fresh()->is_active);
            }
        }
    }

    public function test_later_changes_to_a_shift_or_rule_do_not_rewrite_past_schedules(): void
    {
        $e = $this->makeEmployee($this->admin);
        $this->assign($e, 'DAY', ['effective_from' => '2027-02-01']);
        $day = $this->shift('DAY');
        app(SaveShiftType::class)->execute($this->admin, ['code' => 'DAY', 'name' => 'Day Shift', 'start_time' => '07:00', 'end_time' => '17:00', 'working_time_rule_id' => $day->working_time_rule_id], $day);
        $rule = $day->rule;
        app(SaveWorkingTimeRule::class)->execute($this->admin, [...$rule->only($rule->getFillable()), 'late_entry_grace_minutes' => 0], $rule);

        $past = $this->resolve($e, '2027-02-15');
        $this->assertSame(['08:00', 10], [$past->startsAt->format('H:i'), $past->rules['late_entry_grace_minutes']]);
        $future = $this->resolve($e, '2027-03-02');
        $this->assertSame(['07:00', 0], [$future->startsAt->format('H:i'), $future->rules['late_entry_grace_minutes']]);
    }

    public function test_the_weekly_pattern_change_applies_from_today_only(): void
    {
        $e = $this->makeEmployee($this->admin);
        $this->assign($e, 'DAY', ['effective_from' => '2027-02-01']);
        $c = $this->calendar();
        app(SaveWorkingCalendar::class)->execute($this->admin, ['code' => 'STANDARD', 'name' => $c->name, 'day_6' => false], $c);
        $this->assertSame('working', $this->resolve($e, '2027-02-27')->status);      // past Saturday
        $this->assertSame('weekly_off', $this->resolve($e, '2027-03-06')->status);   // coming Saturday
    }

    public function test_holidays_are_unique_per_date_and_the_past_is_protected(): void
    {
        $list = $this->holidayList();
        $save = app(SaveHoliday::class);
        $h = $save->execute($this->admin, $list, ['date' => '2027-03-10', 'description' => 'Test holiday', 'type' => 'public']);
        $this->assertInvalid('date', fn () => $save->execute($this->admin, $list, ['date' => '2027-03-10', 'description' => 'Again', 'type' => 'company']));
        $this->assertInvalid('date', fn () => $save->execute($this->admin, $list, ['date' => '2028-01-01', 'description' => 'Outside', 'type' => 'company']));
        $this->assertInvalid('reason', fn () => $save->execute($this->admin, $list, ['date' => '2027-02-10', 'description' => 'Past', 'type' => 'public']));
        $past = $save->execute($this->admin, $list, ['date' => '2027-02-10', 'description' => 'Past', 'type' => 'public', 'reason' => 'Missed when entering']);
        app(RemoveHoliday::class)->execute($this->admin, $h);
        $this->expectException(DomainException::class);
        app(RemoveHoliday::class)->execute($this->admin, $past);
    }

    public function test_bulk_entry_is_all_or_nothing_and_weekly_offs_and_copies_add_no_holidays(): void
    {
        $list = $this->holidayList();
        $bulk = app(AddHolidays::class);
        $this->assertInvalid('bulk', fn () => $bulk->execute($this->admin, $list, "2027-04-14, public, New Year\n2027-04-14, public, Duplicate"));
        $this->assertSame(0, Holiday::count());
        $this->assertSame(1, $bulk->execute($this->admin, $list, '2027-04-14, public, Test New Year'));

        $added = app(GenerateWeeklyOffs::class)->execute($this->admin, $list, $this->calendar());
        $this->assertSame(43, $added); // Sundays from 1 March 2027
        $this->assertSame(0, app(GenerateWeeklyOffs::class)->execute($this->admin, $list, $this->calendar()));

        $next = app(CopyHolidayList::class)->execute($this->admin, $list, ['code' => 'H2028', 'name' => 'Holidays 2028', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']);
        $this->assertSame(['weekly_off'], $next->holidays()->pluck('type')->unique()->values()->all());
    }

    public function test_configuration_needs_its_permissions(): void
    {
        $viewer = $this->userWithPermissions('hr.shift-types.view', 'hr.holiday-lists.view');
        try {
            app(SaveShiftBreaks::class)->execute($viewer, $this->shift('DAY'), []);
            $this->fail('breaks changed without permission');
        } catch (AuthorizationException) {
            $this->assertSame(3, $this->shift('DAY')->breaks()->count());
        }
        $this->expectException(AuthorizationException::class);
        app(SaveHoliday::class)->execute($viewer, $this->holidayList(), ['date' => '2027-05-01', 'description' => 'x', 'type' => 'public']);
    }
}
