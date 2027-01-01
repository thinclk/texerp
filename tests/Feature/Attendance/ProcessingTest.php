<?php

namespace Tests\Feature\Attendance;

use App\Modules\Attendance\Actions\SaveAttendanceSettings;
use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\HR\Services\ShiftVersions;

class ProcessingTest extends AttendanceTestCase
{
    private const DATE = '2027-03-02'; // Tuesday

    private function codes(string $date = self::DATE): array
    {
        return $this->record($date)->exception_codes;
    }

    private function confirmDataThrough(string $date): void
    {
        app(SaveAttendanceSettings::class)->execute($this->officer, ['allow_self_approval' => false, 'data_complete_through' => $date, 'duplicate_window_seconds' => 60]);
    }

    public function test_explicit_in_out_first_in_last_out_with_paid_breaks_not_deducted(): void
    {
        $r = $this->processed(self::DATE, ['07:55' => 'in', '12:00' => 'out', '12:30' => 'in', '18:05' => 'out']);

        $this->assertSame('present', $r->classification);
        $this->assertSame(610, $r->worked_minutes); // 07:55 - 18:05
        $this->assertSame(610, $r->adjusted_minutes);
        $this->assertSame(60, $r->paid_break_minutes);
        $this->assertSame('07:55', $r->first_in->format('H:i'));
        $this->assertSame('18:05', $r->last_out->format('H:i'));
        $this->assertSame(1, $r->revision);
    }

    public function test_a_gap_is_a_paid_break_only_in_its_configured_time_or_when_punched_as_one(): void
    {
        $this->configure('DAY', ['hours_method' => 'matched_intervals']);

        // No break times are configured, so a plain OUT/IN gap is just time away.
        $r = $this->processed(self::DATE, ['08:00' => 'in', '12:00' => 'out', '12:30' => 'in', '18:00' => 'out']);
        $this->assertSame([570, 30, 570], [$r->worked_minutes, $r->break_minutes, $r->adjusted_minutes]);
        $this->assertContains('unclassified_gap', $r->exception_codes);

        // Punched as a break: given back once.
        $r = $this->processed('2027-03-03', ['08:00' => 'in', '12:00' => 'break_out', '12:30' => 'break_in', '18:00' => 'out']);
        $this->assertSame([570, 600, 600], [$r->worked_minutes, $r->adjusted_minutes, $r->payable_minutes]);
        $this->assertNotContains('unclassified_gap', $r->exception_codes);
    }

    public function test_a_configured_break_time_credits_only_the_overlap_and_payable_time_stays_inside_the_shift(): void
    {
        $this->travelToDate('2027-03-01 09:00:00');
        $this->shift('DAY')->breaks()->where('name', 'Lunch')->update(['start_time' => '12:00', 'end_time' => '12:30']);
        $this->travelToDate('2027-03-15 09:00:00');
        $this->configure('DAY', ['hours_method' => 'matched_intervals']);

        // Away 12:00-14:00: thirty minutes are lunch, the other ninety are not.
        $r = $this->processed(self::DATE, ['07:30' => 'in', '12:00' => 'out', '14:00' => 'in', '19:00' => 'out']);
        $this->assertSame([570, 600], [$r->worked_minutes, $r->adjusted_minutes]);
        $this->assertSame(510, $r->payable_minutes); // 08:00-12:00 + 14:00-18:00 + 30 minutes of lunch
    }

    public function test_unrecorded_unpaid_breaks_are_deducted_only_when_the_rule_says_so_and_never_twice(): void
    {
        $this->shift('DAY')->breaks()->where('name', 'Lunch')->update(['is_paid' => false]);
        $this->configure('DAY', ['deduct_unpaid_breaks' => true, 'hours_method' => 'matched_intervals']);

        $r = $this->processed(self::DATE, ['08:00' => 'in', '18:00' => 'out']);
        $this->assertSame([600, 570], [$r->worked_minutes, $r->adjusted_minutes]);

        $r = $this->processed('2027-03-03', ['08:00' => 'in', '12:00' => 'out', '12:30' => 'in', '18:00' => 'out']);
        $this->assertSame([570, 570], [$r->worked_minutes, $r->adjusted_minutes]);
    }

    public function test_alternating_punches(): void
    {
        $this->configure('DAY', ['punch_method' => 'alternating', 'hours_method' => 'matched_intervals']);
        $r = $this->processed(self::DATE, ['08:00' => 'in', '12:00' => 'in', '13:00' => 'in', '18:00' => 'in']);

        $this->assertSame(540, $r->worked_minutes);
        $this->assertSame('present', $r->classification);
    }

    public function test_missing_in_and_missing_out_are_never_guessed(): void
    {
        $r = $this->processed(self::DATE, ['08:00' => 'in']);
        $this->assertSame(['pending', null, null], [$r->classification, $r->worked_minutes, $r->last_out]);
        $this->assertSame(['missing_out'], $this->codes());

        $r = $this->processed('2027-03-03', ['18:00' => 'out']);
        $this->assertSame('pending', $r->classification);
        $this->assertContains('missing_in', $r->exception_codes);
    }

    public function test_invalid_sequence_under_matched_intervals_and_duplicate_punches(): void
    {
        $this->configure('DAY', ['hours_method' => 'matched_intervals']);
        $r = $this->processed(self::DATE, ['08:00' => 'in', '09:00' => 'in', '18:00' => 'out']);
        $this->assertSame('pending', $r->classification);
        $this->assertContains('invalid_sequence', $r->exception_codes);

        $this->punch('2027-03-03 08:00:00', 'in');
        $this->punch('2027-03-03 08:00:30', 'in');
        $r = $this->processed('2027-03-03', ['18:00' => 'out']);
        $this->assertSame('present', $r->classification);
        $this->assertContains('duplicate_punch', $r->exception_codes);
    }

    public function test_unconfigured_working_time_rule_requires_configuration(): void
    {
        $this->shift('DAY')->rule->update(['punch_method' => null]);
        $this->shift('DAY')->versions()->get()->each(fn ($v) => $v->update(['snapshot' => ['rule' => ['punch_method' => null] + $v->snapshot['rule']] + $v->snapshot]));

        $r = $this->processed(self::DATE, ['08:00' => 'in', '18:00' => 'out']);
        $this->assertSame(['pending', 'needs_config', null], [$r->classification, $r->processing_status, $r->worked_minutes]);
        $this->assertContains('missing_config', $r->exception_codes);
    }

    public function test_grace_periods(): void
    {
        $r = $this->processed(self::DATE, ['08:05' => 'in', '17:55' => 'out']);
        $this->assertSame([false, false, 5, 5], [$r->is_late, $r->is_early, $r->late_minutes, $r->early_minutes]);

        $r = $this->processed('2027-03-03', ['08:11' => 'in', '17:30' => 'out']);
        $this->assertSame([true, true, 11, 30], [$r->is_late, $r->is_early, $r->late_minutes, $r->early_minutes]);
        $this->assertContains('late_entry', $r->exception_codes);
        $this->assertContains('early_exit', $r->exception_codes);
    }

    public function test_thresholds_decide_half_day_and_absent(): void
    {
        $this->configure('DAY', ['full_day_minutes' => 480, 'half_day_minutes' => 240, 'absent_below_minutes' => 60]);

        $this->assertSame('half_day', $this->processed(self::DATE, ['08:00' => 'in', '13:00' => 'out'])->classification);
        $this->assertSame('absent', $this->processed('2027-03-03', ['08:00' => 'in', '08:30' => 'out'])->classification);
        $this->assertSame('pending', $this->processed('2027-03-04', ['08:00' => 'in', '11:00' => 'out'])->classification);
    }

    public function test_missing_data_is_not_absence_until_source_data_is_confirmed_complete(): void
    {
        $this->process(self::DATE);
        $this->assertSame('pending', $this->record(self::DATE)->classification);
        $this->assertSame(['no_punches'], $this->codes());

        $this->confirmDataThrough(self::DATE);
        $this->process(self::DATE);
        $this->assertSame('absent', $this->record(self::DATE)->classification);
        $this->assertSame([], $this->codes());
        $this->assertSame(2, $this->record(self::DATE)->revision);
    }

    public function test_overnight_shift_keeps_next_morning_checkout_on_the_start_date(): void
    {
        $this->roster($this->employee, '2027-03-15', 'NIGHT', $this->admin);
        $this->roster($this->employee, '2027-03-16', null, $this->admin);
        $this->punch('2027-03-15 08:30:00', 'out'); // yesterday's shift window does not include this

        $this->travelToDate('2027-03-16 03:00:00');
        $this->confirmDataThrough('2027-03-14');
        $this->punch('2027-03-15 19:55:00', 'in');
        $this->process('2027-03-15');
        $r = $this->record('2027-03-15');
        $this->assertSame(['pending', 'pending'], [$r->classification, $r->processing_status]);
        $this->assertNotContains('missing_out', $r->exception_codes);

        $this->travelToDate('2027-03-16 11:00:00');
        $this->punch('2027-03-16 08:05:00', 'out');
        $this->process('2027-03-15', '2027-03-16');
        $r = $this->record('2027-03-15');
        $this->assertSame('2027-03-16 08:05', $r->last_out->format('Y-m-d H:i'));
        $this->assertSame(730, $r->worked_minutes);
        $tuesday = $this->record('2027-03-16');
        $this->assertNull($tuesday?->first_in);
        $this->assertNull($tuesday?->last_out);
    }

    public function test_overnight_across_month_and_year_end_and_a_holiday_boundary(): void
    {
        $this->configure('NIGHT', ['identify_holiday_overtime' => true]);
        $this->travelToDate('2027-03-15 09:00:00');
        $this->holidayList()->holidays()->create(['date' => '2027-04-01', 'description' => 'Holiday', 'type' => 'public', 'calendar_key' => 0]);
        $this->travelToDate('2027-03-31 09:00:00');
        $this->roster($this->employee, '2027-03-31', 'NIGHT', $this->admin);
        $this->travelToDate('2027-12-31 09:00:00');
        $this->roster($this->employee, '2027-12-31', 'NIGHT', $this->admin);
        $this->roster($this->employee, '2028-01-01', null, $this->admin);

        $this->travelToDate('2028-01-02 09:00:00');
        foreach (['2027-03-31 20:00:00' => 'in', '2027-04-01 08:00:00' => 'out', '2027-12-31 20:00:00' => 'in', '2028-01-01 08:00:00' => 'out'] as $at => $type) {
            $this->punch($at, $type);
        }
        $this->process('2027-03-31');
        $this->process('2027-12-31');

        $march = $this->record('2027-03-31');
        $this->assertSame(720, $march->worked_minutes);
        $this->assertSame(480, $march->ot_holiday_minutes); // only the minutes after midnight
        $this->assertNull($march->holiday_type);            // the shift date keeps its own classification
        $this->assertCount(2, $march->snapshot['segments']);
        $this->assertSame(720, $this->record('2027-12-31')->worked_minutes);
    }

    public function test_a_punch_that_fits_two_shifts_is_flagged_and_used_by_neither(): void
    {
        $this->travelToDate('2027-03-15 06:00:00');
        $this->roster($this->employee, '2027-03-15', 'NIGHT', $this->admin);
        $this->travelToDate('2027-03-17 12:00:00');
        $punch = $this->punch('2027-03-16 07:30:00', 'out'); // night check-out window and Tuesday's day check-in window
        $this->process('2027-03-15', '2027-03-16');

        foreach (['2027-03-15', '2027-03-16'] as $date) {
            $r = $this->record($date);
            $this->assertContains('conflicting_shift', $r->exception_codes);
            $this->assertNotContains($punch->id, array_column($r->snapshot['punches'], 'id'));
        }
    }

    public function test_weekly_off_holiday_and_holiday_work(): void
    {
        $this->travelToDate('2027-03-01 09:00:00');
        $this->holidayList()->holidays()->create(['date' => '2027-03-03', 'description' => 'Poya', 'type' => 'public', 'calendar_key' => 0]);
        $this->travelToDate('2027-03-15 09:00:00');

        $this->process('2027-03-03');
        $this->process('2027-03-07'); // Sunday
        $this->assertSame('public_holiday', $this->record('2027-03-03')->classification);
        $this->assertSame('weekly_off', $this->record('2027-03-07')->classification);

        $this->day('2027-03-07', ['08:00' => 'in', '12:00' => 'out']);
        $this->process('2027-03-07');
        $r = $this->record('2027-03-07');
        $this->assertSame(['holiday_worked', 'weekly_off'], [$r->classification, $r->holiday_type]);
        $this->assertContains('holiday_discrepancy', $r->exception_codes);
        $this->assertContains('unscheduled', $r->exception_codes);

        $this->travelToDate('2027-03-20 09:00:00');
        $this->roster($this->employee, '2027-03-21', 'DAY', $this->admin);
        $this->travelToDate('2027-03-22 09:00:00');
        $this->process('2027-03-21');
        $r = $this->record('2027-03-21');
        $this->assertSame('pending', $r->classification); // scheduled, but nothing proves attendance
        $this->assertContains('holiday_discrepancy', $r->exception_codes);
    }

    public function test_future_and_not_yet_started_shifts_are_not_processed(): void
    {
        $this->travelToDate('2027-03-15 06:00:00');
        $result = $this->process('2027-03-15');
        $this->assertSame(1, $result['counts']['skipped']);
        $this->assertNull($this->record('2027-03-15'));
        $this->assertInvalid('to', fn () => $this->process('2027-03-15', '2027-03-20'));
    }

    public function test_reprocessing_is_idempotent_and_simulation_writes_nothing(): void
    {
        $this->day(self::DATE, ['08:00' => 'in', '18:00' => 'out']);
        $preview = $this->process(self::DATE, simulate: true);
        $this->assertSame(1, $preview['counts']['created']);
        $this->assertNull($this->record(self::DATE));

        $this->assertSame(1, $this->process(self::DATE)['counts']['created']);
        $again = $this->process(self::DATE);
        $this->assertSame([0, 0, 1], [$again['counts']['created'], $again['counts']['updated'], $again['counts']['unchanged']]);
        $this->assertSame(1, $this->record(self::DATE)->revisions()->count());
        $this->assertSame(0, AttendanceException::query()->whereDate('date', self::DATE)->whereIn('status', ['open'])->where('severity', 'critical')->count());
    }

    public function test_the_applied_schedule_is_snapshotted_and_survives_later_configuration_changes(): void
    {
        $before = $this->processed(self::DATE, ['08:05' => 'in', '18:00' => 'out']);
        $this->assertSame('08:00', $before->starts_at->format('H:i'));

        $this->shift('DAY')->rule->update(['late_entry_grace_minutes' => 0]);
        app(ShiftVersions::class)->record($this->shift('DAY')); // applies from today only
        $this->process(self::DATE);
        $after = $this->record(self::DATE);
        $this->assertFalse($after->is_late);
        $this->assertSame(10, $after->snapshot['rules']['late_entry_grace_minutes']);
    }
}
