<?php

namespace Tests\Feature\Payroll;

use App\Modules\Attendance\Models\Record;
use App\Modules\HR\Actions\AssignShift;
use App\Modules\HR\Actions\CreateTemporaryAssignment;
use App\Modules\HR\Actions\TransferEmployee;
use App\Modules\Payroll\Actions\ChangePayrollRun;
use App\Modules\Payroll\Actions\SavePayrollSettings;
use Illuminate\Validation\ValidationException;

/** Pay types, part periods, organisation history and division costing. */
class PayrollScenariosTest extends PayrollTestCase
{
    public function test_daily_and_hourly_pay_follow_verified_attendance(): void
    {
        $hourlyEmployee = $this->makeEmployee($this->admin, ['first_name' => 'Kamal']);
        $this->assign($hourlyEmployee);
        $this->compensate($this->employee, 'DAILY', '2000');
        $this->compensate($hourlyEmployee, 'HOURLY', '300');
        app(SavePayrollSettings::class)->execute($this->officer, self::SETTINGS);
        $this->march();
        $this->march($hourlyEmployee);
        $this->generate();

        $daily = $this->slip();
        $records = Record::query()->where('employee_id', $this->employee->id);
        $days = (float) (clone $records)->sum('worked_days') + (float) (clone $records)->sum('paid_leave_days');
        $this->assertSame([], $daily->blockers);
        $this->assertEqualsWithDelta($days * 2000, (float) $daily->basic, 0.001);

        $hourly = $this->slip($hourlyEmployee);
        $minutes = (int) Record::query()->where('employee_id', $hourlyEmployee->id)->sum('payable_minutes');
        $this->assertSame([], $hourly->blockers);
        $this->assertGreaterThan(0, $minutes);
        $this->assertEqualsWithDelta($minutes * 300 / 60, (float) $hourly->basic, 0.01);
    }

    public function test_joining_and_leaving_inside_the_period_prorate_a_monthly_salary(): void
    {
        $this->travelToDate('2027-04-02 09:00:00');
        $joiner = $this->makeEmployee($this->admin, ['first_name' => 'Joiner', 'date_of_joining' => '2027-03-16']);
        app(AssignShift::class)->execute($this->admin, [$joiner->id], ['shift_type_id' => $this->shift('DAY')->id, 'effective_from' => '2027-03-16']);
        $this->compensate($joiner, 'MONTHLY', '31000');
        $this->compensate($this->employee, 'MONTHLY', '31000');
        $this->employee->forceFill(['last_working_date' => '2027-03-10'])->save();
        app(SavePayrollSettings::class)->execute($this->officer, self::SETTINGS);
        $this->generate();

        // 31 calendar days, so one day is 1,000.
        $this->assertSame('16000.00', $this->slip($joiner)->basic);
        $this->assertSame('10000.00', $this->slip()->basic);
    }

    public function test_history_is_kept_through_transfers_and_rate_changes(): void
    {
        $this->compensate($this->employee);
        app(SavePayrollSettings::class)->execute($this->officer, self::SETTINGS);
        $this->march();
        $run = $this->generate()['run'];
        app(ChangePayrollRun::class)->finalise($this->officer, $run);
        $before = $this->slip()->only(['division_id', 'department_id', 'basic', 'net', 'cost', 'snapshot']);

        app(TransferEmployee::class)->execute($this->admin, $this->employee, ['effective_date' => '2027-04-01',
            'division_id' => $this->division('SHARED')->id, 'department_id' => $this->department('HR')->id]);
        $this->compensate($this->employee->refresh(), 'MONTHLY', '90000', '2027-04-01');

        $this->assertEquals($before, $this->slip()->only(array_keys($before)));
        $record = $this->record('2027-03-02');
        $this->assertSame($this->division('KNIT')->id, $record->division_id);
    }

    public function test_reprocessing_an_old_day_uses_the_assignment_of_that_day(): void
    {
        app(TransferEmployee::class)->execute($this->admin, $this->employee, ['effective_date' => '2027-03-10',
            'division_id' => $this->division('SHARED')->id, 'department_id' => $this->department('HR')->id]);
        app(CreateTemporaryAssignment::class)->execute($this->admin, $this->employee->refresh(), [
            'division_id' => $this->division('GARMENT')->id, 'starts_at' => '2027-03-11 00:00', 'ends_at' => '2027-03-11 23:59']);
        foreach (['2027-03-02', '2027-03-11', '2027-03-12'] as $date) {
            $this->day($date, ['08:00' => 'in', '18:00' => 'out']);
            $this->process($date);
        }

        $this->assertSame($this->division('KNIT')->id, $this->record('2027-03-02')->division_id);
        $this->assertSame($this->division('SHARED')->id, $this->record('2027-03-12')->division_id);
        $this->assertSame($this->division('GARMENT')->id, $this->record('2027-03-11')->work_division_id);
        // The home division does not change for a temporary assignment.
        $this->assertSame($this->division('SHARED')->id, $this->record('2027-03-11')->division_id);
    }

    public function test_division_cost_allocation_reconciles_with_the_slip(): void
    {
        $this->compensate($this->employee);
        $this->travelToDate('2027-04-02 09:00:00');
        $this->generate();
        $slip = $this->slip();
        $knit = $this->division('KNIT')->id;
        $garment = $this->division('GARMENT')->id;
        $change = app(ChangePayrollRun::class);

        try {
            $change->allocate($this->officer, $slip, [$knit => '60', $garment => '30']);
            $this->fail('An allocation of 90% was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('allocation', $e->errors());
        }
        $change->allocate($this->officer, $slip, [$knit => '33.33', $garment => '66.67']);
        $this->assertEqualsWithDelta((float) $slip->cost, (float) $slip->allocations()->sum('amount'), 0.001);
        $this->assertSame(2, $slip->allocations()->count());
    }
}
