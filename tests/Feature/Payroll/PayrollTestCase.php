<?php

namespace Tests\Feature\Payroll;

use App\Modules\Attendance\Actions\VerifyAttendance;
use App\Modules\Attendance\Models\Record;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\HR\Actions\SaveCompensation;
use App\Modules\HR\Actions\SaveSalaryComponent;
use App\Modules\HR\Models\CompensationAssignment;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\SalaryCalculationType;
use App\Modules\HR\Services\ScheduleResolver;
use App\Modules\Leave\Actions\ChangeLeaveStatus;
use App\Modules\Leave\Actions\SaveLeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Overtime\Actions\ChangeOvertimeStatus;
use App\Modules\Overtime\Actions\DetectOvertime;
use App\Modules\Overtime\Actions\SaveOvertimeRule;
use App\Modules\Overtime\Models\OvertimeClaim;
use App\Modules\Payroll\Actions\AssignSalaryStructure;
use App\Modules\Payroll\Actions\GeneratePayroll;
use App\Modules\Payroll\Actions\SaveSalaryStructure;
use App\Modules\Payroll\Actions\SaveStatutoryRule;
use App\Modules\Payroll\Models\Slip;
use Database\Seeders\LeaveSeeder;
use Tests\Feature\Attendance\AttendanceTestCase;

/** A synthetic March 2027 on the DAY shift. Rates are test values, not statutory facts. */
abstract class PayrollTestCase extends AttendanceTestCase
{
    protected const SETTINGS = ['proration_basis' => 'calendar_days', 'ot_divisor_hours' => '240', 'hours_per_day' => '8', 'late_deduction' => 'none',
        'statutory_contributions' => 'not_applicable', 'income_tax' => 'not_applicable'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LeaveSeeder::class);
        $this->officer = $this->payrollUser();
    }

    protected function payrollUser(string ...$without)
    {
        return $this->userWithPermissions(...array_values(array_diff(array_merge(...array_map(
            fn ($m) => PermissionCatalog::forModule($m), ['attendance', 'hr', 'leave', 'overtime', 'payroll'])), $without)));
    }

    protected function compensate(Employee $employee, string $type = 'MONTHLY', string $rate = '60000', ?string $from = null): CompensationAssignment
    {
        return app(SaveCompensation::class)->execute($this->officer, $employee, [
            'salary_calculation_type_id' => SalaryCalculationType::query()->where('code', $type)->value('id'), 'base_rate' => $rate,
            'effective_from' => $from ?? $employee->date_of_joining->toDateString(), 'revision_reason' => $from ? 'Synthetic revision' : null,
        ]);
    }

    /** Full attendance for every working day of March, one unpaid day, two hours after the shift, then verified. */
    protected function march(?Employee $employee = null, string $from = '2027-03-01', string $to = '2027-03-31'): void
    {
        $employee ??= $this->employee;
        $this->configure('DAY', ['identify_late_overtime' => true, 'full_day_minutes' => 480, 'half_day_minutes' => 240, 'absent_below_minutes' => 60]);
        $this->travelToDate('2027-04-02 09:00:00');
        $unpaid = app(SaveLeaveRequest::class)->execute($this->officer, ['employee_id' => $employee->id,
            'leave_type_id' => LeaveType::query()->where('code', 'NOPAY')->value('id'), 'from_date' => '2027-03-10', 'reason' => 'Test']);
        app(ChangeLeaveStatus::class)->submit($this->officer, $unpaid);
        app(ChangeLeaveStatus::class)->approve($this->payrollUser(), $unpaid);
        foreach (app(ScheduleResolver::class)->resolveRange(collect([$employee]), $from, $to)[$employee->id] as $date => $s) {
            if ($s->status === 'working' && $date !== '2027-03-10') {
                $this->day($date, ['08:00' => 'in', $date === '2027-03-02' ? '20:00' : '18:00' => 'out'], $employee);
            }
        }
        $this->process($from, $to);
        $ids = Record::query()->where('employee_id', $employee->id)->pluck('id')->all();
        app(VerifyAttendance::class)->execute($this->officer, $ids);
    }

    protected function overtime(): void
    {
        app(SaveOvertimeRule::class)->execute($this->officer, ['code' => 'AFTER', 'name' => 'After shift', 'category' => 'after_shift', 'effective_from' => '2027-01-01',
            'rounding_mode' => 'down', 'multiplier' => '1.5']);
        app(DetectOvertime::class)->execute($this->officer, '2027-03-01', '2027-03-31');
        $claim = OvertimeClaim::query()->sole();
        app(ChangeOvertimeStatus::class)->submit($this->officer, $claim);
        app(ChangeOvertimeStatus::class)->approve($this->payrollUser(), $claim);
    }

    protected function configureContributions(): void
    {
        app(SaveStatutoryRule::class)->execute($this->officer, ['code' => 'EPF', 'name' => 'Test fund', 'kind' => 'contribution', 'effective_from' => '2027-01-01',
            'employee_rate' => '8', 'employer_rate' => '12', 'base_codes' => 'BASIC', 'is_active' => true, 'verification_note' => 'Synthetic test rate']);
    }

    protected function structure(CompensationAssignment $assignment): void
    {
        $component = app(SaveSalaryComponent::class)->execute($this->officer, ['code' => 'TESTALLOW', 'name' => 'Test allowance', 'classification' => 'earning']);
        $structure = app(SaveSalaryStructure::class)->execute($this->officer, ['code' => 'STD', 'name' => 'Standard', 'effective_from' => '2027-01-01',
            'lines' => [['salary_component_id' => $component->id, 'method' => 'formula', 'formula' => 'min(BASE * 0.1, 5000)']]]);
        app(AssignSalaryStructure::class)->execute($this->officer, $assignment, $structure->id);
    }

    protected function generate(): array
    {
        return app(GeneratePayroll::class)->execute($this->officer, '2027-03');
    }

    protected function slip(?Employee $employee = null): Slip
    {
        return Slip::query()->where('employee_id', ($employee ?? $this->employee)->id)->where('status', '!=', 'reversed')->sole();
    }
}
