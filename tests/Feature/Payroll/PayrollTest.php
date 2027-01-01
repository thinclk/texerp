<?php

namespace Tests\Feature\Payroll;

use App\Modules\Attendance\Actions\ReopenAttendance;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\HR\Actions\SaveSalaryComponent;
use App\Modules\Payroll\Actions\ChangePayrollRun;
use App\Modules\Payroll\Actions\ManageLoan;
use App\Modules\Payroll\Actions\ManagePayrollInput;
use App\Modules\Payroll\Actions\SavePayrollSettings;
use App\Modules\Payroll\Actions\SaveSalaryStructure;
use App\Modules\Payroll\Actions\SaveStatutoryRule;
use App\Modules\Payroll\Livewire\Configuration;
use App\Modules\Payroll\Livewire\Processing;
use App\Modules\Payroll\Livewire\RunPage;
use App\Modules\Payroll\Livewire\Structures;
use App\Modules\Payroll\Models\Loan;
use App\Modules\Payroll\Models\Slip;
use App\Modules\Reporting\Actions\ExportReport;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

/** Salary calculation end to end: monthly pay with overtime, leave and recoveries; readiness; access. */
class PayrollTest extends PayrollTestCase
{
    public function test_a_month_end_to_end_with_overtime_leave_advance_and_contributions(): void
    {
        $assignment = $this->compensate($this->employee);
        $this->structure($assignment);
        $this->configureContributions();
        app(SavePayrollSettings::class)->execute($this->officer, ['statutory_contributions' => 'apply'] + self::SETTINGS);
        $this->march();
        $this->overtime();
        app(ManageLoan::class)->issue($this->officer, ['employee_id' => $this->employee->id, 'type' => 'advance', 'principal' => '10000', 'installment' => '4000', 'issue_date' => '2027-03-05', 'deduct_from' => '2027-03-31']);

        $run = $this->generate()['run'];
        $slip = $this->slip();
        $lines = $slip->lines->pluck('amount', 'code')->map(fn ($a) => (string) $a)->all();

        $this->assertSame([], $slip->blockers);
        $this->assertSame(['BASIC' => '60000.00', 'NOPAY' => '1935.48', 'TESTALLOW' => '5000.00', 'OT_AFTER_SHIFT' => '750.00', 'EPF_EE' => '4645.16', 'EPF_ER' => '6967.74', 'ADVANCE' => '4000.00'], $lines);
        $this->assertSame(['65750.00', '10580.64', '55169.36', '6967.74', '70782.26'], [$slip->gross, $slip->deductions, $slip->net, $slip->employer, $slip->cost]);
        $this->assertSame($slip->cost, (string) $slip->allocations->sole()->amount);

        app(ChangePayrollRun::class)->finalise($this->officer, $run);
        $this->assertSame('finalised', $this->slip()->status);
        $this->assertSame('6000.00', Loan::query()->sole()->balance());

        // The period is closed for attendance, and nothing is paid twice.
        $record = $this->record('2027-03-02');
        $this->assertRefused(fn () => app(ReopenAttendance::class)->execute($this->officer, $record, 'x'), DomainException::class);
        $this->assertSame(0, $this->generate()['slips']);
        $this->assertSame(1, Slip::query()->count());

        $csv = app(ExportReport::class)->execute($this->officer, 'payroll-register', ['from' => '2027-03-01', 'to' => '2027-03-31']);
        $this->assertStringContainsString('55169.36', $csv);
        $this->actingAs($this->officer)->withSession($this->freshSession());
        $this->get(route('payroll.slips.show', $slip->id))->assertOk()->assertSee('55,169.36')->assertDontSee('DRAFT');

        // Reversal before payment restores the advance and allows a new slip; payment then closes the door.
        app(ChangePayrollRun::class)->reverse($this->officer, $run, 'Wrong allowance');
        $this->assertSame('10000.00', Loan::query()->sole()->balance());
        $again = $this->generate()['run'];
        app(ChangePayrollRun::class)->finalise($this->officer, $again);
        $this->assertSame(1, app(ChangePayrollRun::class)->markPaid($this->officer, [$this->slip()->id], 'TEST-1'));
        $this->assertRefused(fn () => app(ChangePayrollRun::class)->reverse($this->officer, $again, 'x'), DomainException::class);
    }

    public function test_missing_policy_and_data_block_instead_of_guessing(): void
    {
        $this->compensate($this->employee);
        $this->travelToDate('2027-04-02 09:00:00');

        $run = $this->generate()['run'];
        $this->assertStringContainsString('no attendance record', implode(' ', $this->slip()->blockers));
        $this->assertRefused(fn () => app(ChangePayrollRun::class)->finalise($this->officer, $run), DomainException::class);

        app(SaveStatutoryRule::class)->execute($this->officer, ['code' => 'EPF', 'name' => 'Test fund', 'kind' => 'contribution', 'effective_from' => '2027-01-01',
            'employee_rate' => '8', 'base_codes' => 'BASIC', 'requires_epf_registration' => true, 'is_active' => true, 'verification_note' => 'Synthetic']);
        $this->generate();
        $this->assertStringContainsString('EPF registration is not recorded', implode(' ', $this->slip()->blockers));
        $this->assertInvalid('verification_note', fn () => app(SaveStatutoryRule::class)->execute($this->officer, ['code' => 'ETF', 'name' => 'x', 'kind' => 'contribution',
            'effective_from' => '2027-01-01', 'employer_rate' => '3', 'base_codes' => 'BASIC', 'is_active' => true]));
    }

    public function test_piece_rate_uses_only_approved_quantities_and_changes_block_finalisation(): void
    {
        $this->compensate($this->employee, 'PIECE_RATE', '12.5');
        $inputs = app(ManagePayrollInput::class);
        $item = $inputs->save($this->officer, ['employee_id' => $this->employee->id, 'date' => '2027-03-12', 'kind' => 'piece', 'quantity' => '400', 'note' => 'Line 1']);
        $this->assertRefused(fn () => $inputs->approve($this->officer, $item), AuthorizationException::class);
        app(SavePayrollSettings::class)->execute($this->officer, self::SETTINGS);
        $this->travelToDate('2027-04-02 09:00:00');

        $run = $this->generate()['run'];
        $this->assertStringContainsString('No approved piece quantity', implode(' ', $this->slip()->blockers));

        $inputs->approve($this->payrollUser(), $item->refresh());
        $this->assertRefused(fn () => app(ChangePayrollRun::class)->finalise($this->officer, $run), DomainException::class);
        $this->generate();
        $this->assertSame([[], '5000.00'], [$this->slip()->blockers, $this->slip()->net]);
        app(ChangePayrollRun::class)->finalise($this->officer, $run);
        $this->assertNotNull($item->refresh()->slip_id);
        $this->assertRefused(fn () => $inputs->save($this->officer, ['employee_id' => $this->employee->id, 'date' => '2027-03-13', 'kind' => 'piece', 'quantity' => '1', 'note' => 'late']), DomainException::class);
    }

    public function test_undecided_statutory_policy_and_pending_items_block_finalisation(): void
    {
        $this->compensate($this->employee, 'PIECE_RATE', '10');
        $inputs = app(ManagePayrollInput::class);
        $piece = fn () => $inputs->save($this->officer, ['employee_id' => $this->employee->id, 'date' => '2027-03-12', 'kind' => 'piece', 'quantity' => '100', 'note' => 'x']);
        $inputs->approve($this->payrollUser(), $piece());
        $waiting = $piece();
        $this->travelToDate('2027-04-02 09:00:00');
        $blockers = function (array $settings) {
            app(SavePayrollSettings::class)->execute($this->officer, $settings);
            $this->generate();

            return implode(' ', $this->slip()->blockers);
        };
        $base = array_diff_key(self::SETTINGS, ['statutory_contributions' => 1, 'income_tax' => 1]);

        // Nothing decided: never silently omitted. A pending item blocks too.
        $undecided = $blockers($base);
        $this->assertStringContainsString('whether statutory contributions apply', $undecided);
        $this->assertStringContainsString('whether income tax apply', $undecided);
        $this->assertStringContainsString('waiting for a decision', $undecided);
        $inputs->cancel($this->payrollUser(), $waiting);

        // "They apply" without an active rule, and "none apply" with one, are both refused.
        $this->assertStringContainsString('no active rule covers', $blockers(['statutory_contributions' => 'apply'] + self::SETTINGS));
        $this->assertSame('', $blockers(self::SETTINGS));
        $this->configureContributions();
        $this->assertStringContainsString('contradicts the decision', $blockers(self::SETTINGS));
    }

    public function test_an_employee_without_a_salary_assignment_gets_a_blocked_slip_not_an_error(): void
    {
        $this->travelToDate('2027-04-02 09:00:00');

        $run = $this->generate()['run'];

        $this->assertStringContainsString('No compensation is recorded', implode(' ', $this->slip()->blockers));
        $this->assertSame('LKR', $this->slip()->currency_code);
        $this->assertRefused(fn () => app(ChangePayrollRun::class)->finalise($this->officer, $run), DomainException::class);
    }

    public function test_formulas_are_validated_and_access_is_restricted(): void
    {
        $component = app(SaveSalaryComponent::class)->execute($this->officer, ['code' => 'BAD', 'name' => 'Bad', 'classification' => 'earning']);
        $this->assertInvalid('lines.0.formula', fn () => app(SaveSalaryStructure::class)->execute($this->officer, ['code' => 'X', 'name' => 'X', 'effective_from' => '2027-01-01',
            'lines' => [['salary_component_id' => $component->id, 'method' => 'formula', 'formula' => 'system(1)']]]));

        $this->compensate($this->employee);
        $this->travelToDate('2027-04-02 09:00:00');
        $run = $this->generate()['run'];

        $garment = $this->restrictToDivisions($this->payrollUser(), 'GARMENT');
        $this->assertSame(0, Slip::query()->visibleTo($garment)->count());
        $this->assertRefused(fn () => app(ChangePayrollRun::class)->finalise($garment, $run), AuthorizationException::class);
        $this->actingAs($garment)->withSession($this->freshSession());
        $this->get(route('payroll.slips.show', $this->slip()->id))->assertNotFound();
        $this->get(route('payroll.runs.show', $run->id))->assertNotFound();

        $this->actingAs($this->userWithPermissions('hr.dashboard.view', 'hr.employees.view'))->withSession($this->freshSession());
        foreach (['payroll.runs.index', 'payroll.slips.index', 'payroll.structures.index', 'payroll.loans.index', 'payroll.configuration', 'reports.payroll-register'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->get(route('payroll.slips.show', $this->slip()->id))->assertForbidden();

        $this->actingAs($this->officer)->withSession($this->freshSession());
        foreach (['payroll.runs.index', 'payroll.slips.index', 'payroll.structures.index', 'payroll.loans.index', 'payroll.configuration'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('core.workspaces.show', 'hr-payroll'))->assertOk()->assertSee('Payroll Processing');
        Livewire::test(RunPage::class, ['run' => $run->id])->call('view', $this->slip()->id)->assertSee('Cost by division');
        Livewire::test(Processing::class)->set('tab', 'inputs')->call('openInput')->call('saveInput')->assertHasErrors('form.note');
        Livewire::test(Structures::class)->set('tab', 'assignments')->assertSee($this->employee->display_name)->set('tab', 'structures')->call('edit')->call('addLine')->call('save')->assertHasErrors('form.code');
        Livewire::test(Configuration::class)->set('settings.cycle_start_day', '40')->call('saveSettings')->assertHasErrors('settings.cycle_start_day')->call('editRule')->assertSee('Where the rate was verified');
    }
}
