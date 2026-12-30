<?php

namespace Tests\Feature\Payroll;

use App\Modules\Payroll\Actions\ChangePayrollRun;
use App\Modules\Payroll\Actions\SavePayrollSettings;
use App\Modules\Payroll\Services\PayrollDashboard;

/** The Payroll workspace shows the slips' own figures and says whether they are draft or finalised. */
class DashboardTest extends PayrollTestCase
{
    public function test_figures_are_labelled_draft_until_finalised_and_follow_scope(): void
    {
        $this->compensate($this->employee);
        app(SavePayrollSettings::class)->execute($this->officer, self::SETTINGS);
        $dash = app(PayrollDashboard::class);
        $card = fn ($user, string $label) => collect($dash->stats($user))->firstWhere('label', $label);
        $this->assertSame('—', $card($this->officer, 'Net salary')['value']);

        $this->march();
        $run = $this->generate()['run'];
        $net = number_format((float) $this->slip()->net, 2);
        $this->assertSame($net, $card($this->officer, 'Net salary')['value']);
        $this->assertStringContainsString('DRAFT', $card($this->officer, 'Net salary')['hint']);

        app(ChangePayrollRun::class)->finalise($this->officer, $run);
        $this->assertStringContainsString('finalised', $card($this->officer, 'Net salary')['hint']);
        $this->assertStringNotContainsString('DRAFT', $card($this->officer, 'Net salary')['hint']);

        $garment = $this->restrictToDivisions($this->payrollUser(), 'GARMENT');
        $this->assertSame('—', $card($garment, 'Net salary')['value']);
        $this->assertSame([], $dash->stats($this->userWithPermissions('payroll.runs.view')), 'no slip permission = no amounts');

        $this->actingAs($this->superAdmin())->withSession($this->freshSession());
        foreach (['hr-payroll' => 'Payroll readiness', 'hr-config' => 'Setup readiness', 'hr-leave' => 'Pending overtime approvals',
            'hr-time' => 'Requires attention', 'hr-lifecycle' => 'Employment category'] as $workspace => $text) {
            $this->get(route('core.workspaces.show', $workspace))->assertOk()->assertSee($text);
        }
        $this->get(route('hr.dashboard'))->assertOk()->assertSee('Workforce by division')->assertSee('On leave today')->assertSee('Present today');
    }
}
