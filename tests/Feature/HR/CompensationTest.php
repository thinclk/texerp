<?php

namespace Tests\Feature\HR;

use App\Modules\Core\Models\AuditLog;
use App\Modules\HR\Actions\SaveCompensation;
use App\Modules\HR\Livewire\Employees\CompensationPanel;
use App\Modules\HR\Livewire\Employees\Show;
use App\Modules\HR\Models\CompensationAssignment;
use App\Modules\HR\Models\SalaryCalculationType;
use App\Modules\HR\Models\SalaryComponent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class CompensationTest extends HrTestCase
{
    private function input(array $over = []): array
    {
        return $over + [
            'salary_calculation_type_id' => SalaryCalculationType::where('code', 'MONTHLY')->value('id'), 'base_rate' => '45000.00',
            'effective_from' => '2026-01-15', 'components' => [
                ['salary_component_id' => SalaryComponent::where('code', 'PRODUCTION_ALLOWANCE')->value('id'), 'amount' => '5000.00'],
                ['salary_component_id' => SalaryComponent::where('code', 'TRAVEL_ALLOWANCE')->value('id'), 'amount' => '2500.50'],
            ],
        ];
    }

    public function test_a_structure_is_saved_with_decimal_amounts_and_the_company_currency(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $a = app(SaveCompensation::class)->execute($admin, $e, $this->input());

        $this->assertSame('LKR', $a->currency_code);
        $this->assertSame('45000.0000', (string) \DB::table('hr_compensation_assignments')->value('base_rate'));
        $this->assertSame(2, $a->components()->count());
        $this->assertSame('2500.50', (string) \DB::table('hr_compensation_components')->where('assignment_id', $a->id)->orderByDesc('id')->value('amount'));
    }

    public function test_a_revision_closes_the_previous_open_period_and_keeps_it_unchanged(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $first = app(SaveCompensation::class)->execute($admin, $e, $this->input());
        $second = app(SaveCompensation::class)->execute($admin, $e, $this->input(['base_rate' => '50000', 'effective_from' => '2026-07-01', 'revision_reason' => 'Annual increment']));

        $first->refresh();
        $this->assertSame('2026-06-30', $first->effective_to->toDateString());
        $this->assertSame('45000.0000', (string) \DB::table('hr_compensation_assignments')->where('id', $first->id)->value('base_rate'), 'the old rate is preserved');
        $this->assertNull($second->effective_to);
        $this->assertSame(2, CompensationAssignment::where('employee_id', $e->id)->count());
    }

    public function test_a_revision_needs_a_reason(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(SaveCompensation::class)->execute($admin, $e, $this->input());
        $this->expectException(ValidationException::class);
        app(SaveCompensation::class)->execute($admin, $e, $this->input(['effective_from' => '2026-07-01']));
    }

    public function test_overlapping_periods_are_refused(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(SaveCompensation::class)->execute($admin, $e, $this->input(['effective_from' => '2026-01-01', 'effective_to' => '2026-06-30']));
        // starts inside an existing CLOSED period
        try {
            app(SaveCompensation::class)->execute($admin, $e, $this->input(['effective_from' => '2026-03-01', 'effective_to' => '2026-09-30', 'revision_reason' => 'x']));
            $this->fail('overlap accepted');
        } catch (ValidationException $ex) {
            $this->assertArrayHasKey('effective_from', $ex->errors());
        }
        // a period that wraps an existing one
        try {
            app(SaveCompensation::class)->execute($admin, $e, $this->input(['effective_from' => '2025-12-01', 'effective_to' => '2026-12-31', 'revision_reason' => 'x']));
            $this->fail('wrapping overlap accepted');
        } catch (ValidationException) {
        }
        // adjacent is fine
        app(SaveCompensation::class)->execute($admin, $e, $this->input(['effective_from' => '2026-07-01', 'revision_reason' => 'next period']));
        $this->assertSame(2, CompensationAssignment::count());
    }

    public function test_only_active_non_basic_components_and_valid_decimals_are_accepted(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $basic = SalaryComponent::where('code', 'BASIC')->value('id');
        foreach ([
            ['components' => [['salary_component_id' => $basic, 'amount' => '1']]],
            ['base_rate' => '12.34567'],
            ['base_rate' => '-5'],
            ['base_rate' => 'abc'],
            ['components' => [['salary_component_id' => SalaryComponent::where('code', 'INCENTIVE')->value('id'), 'amount' => '1.999']]],
        ] as $bad) {
            try {
                app(SaveCompensation::class)->execute($admin, $e, $this->input($bad));
                $this->fail('accepted '.json_encode($bad));
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, CompensationAssignment::count());
    }

    public function test_piece_daily_and_hourly_rates_are_supported(): void
    {
        $admin = $this->hrUser();
        foreach (['DAILY' => '1500', 'HOURLY' => '250.5', 'PIECE_RATE' => '12.3456'] as $code => $rate) {
            $e = $this->makeEmployee($admin, ['first_name' => $code]);
            $a = app(SaveCompensation::class)->execute($admin, $e, $this->input(['salary_calculation_type_id' => SalaryCalculationType::where('code', $code)->value('id'), 'base_rate' => $rate, 'components' => []]));
            $this->assertSame($code, $a->calculationType->code);
        }
    }

    public function test_compensation_changes_need_permission_and_scope_and_amounts_stay_out_of_the_audit_log(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        try {
            app(SaveCompensation::class)->execute($this->hrUser('hr.compensation.update'), $e, $this->input());
            $this->fail('allowed without permission');
        } catch (AuthorizationException) {
        }
        try {
            app(SaveCompensation::class)->execute($this->restrictToDivisions($this->hrUser(), 'GARMENT'), $e, $this->input());
            $this->fail('allowed outside scope');
        } catch (AuthorizationException) {
        }
        app(SaveCompensation::class)->execute($admin, $e, $this->input(['base_rate' => '123456.78']));
        $audit = AuditLog::where('event', 'hr.compensation.revised')->firstOrFail();
        $this->assertStringNotContainsString('123456', json_encode($audit->new_values));
        $this->assertStringNotContainsString('123456', json_encode($e->events()->get()->toArray()));
    }

    public function test_the_compensation_tab_is_closed_to_users_without_the_permission(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(SaveCompensation::class)->execute($admin, $e, $this->input(['base_rate' => '98765.43']));

        $this->actingAs($this->hrUser('hr.compensation.view'));
        Livewire::test(Show::class, ['employee' => $e->id])->set('tab', 'compensation')->assertDontSee('98,765.43')->assertDontSee('Compensation');
        Livewire::test(CompensationPanel::class, ['employeeId' => $e->id])->assertForbidden();

        $this->actingAs($this->restrictToDivisions($this->hrUser(), 'GARMENT'));
        $this->get(route('hr.employees.show', $e))->assertForbidden();

        $this->actingAs($admin);
        Livewire::test(Show::class, ['employee' => $e->id])->set('tab', 'compensation')->assertSee('98,765.43');
    }

    public function test_the_compensation_panel_saves_a_revision(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $this->actingAs($admin);
        Livewire::test(CompensationPanel::class, ['employeeId' => $e->id])
            ->call('openForm')->set('form.salary_calculation_type_id', (string) SalaryCalculationType::where('code', 'MONTHLY')->value('id'))
            ->set('form.base_rate', '30000')->set('form.effective_from', '2026-02-01')->call('save')->assertHasNoErrors();
        $this->assertSame(1, CompensationAssignment::where('employee_id', $e->id)->count());
    }
}
