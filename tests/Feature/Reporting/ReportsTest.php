<?php

namespace Tests\Feature\Reporting;

use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\Reporting\Actions\ExportReport;
use App\Modules\Reporting\Livewire\ReportPage;
use App\Modules\Reporting\Support\ReportRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use Tests\Feature\Attendance\AttendanceTestCase;

class ReportsTest extends AttendanceTestCase
{
    public function test_every_registered_report_renders_and_exports(): void
    {
        $this->processed('2027-03-02', ['08:00' => 'in', '18:00' => 'out']);
        $this->officer = $this->userWithPermissions(...array_merge(...array_map(
            fn ($m) => PermissionCatalog::forModule($m), ['attendance', 'hr', 'leave', 'overtime', 'payroll'])));
        $this->actingAs($this->officer)->withSession($this->freshSession());
        $filters = ['from' => '2027-03-01', 'to' => '2027-03-05', 'search' => ''];
        $reports = app(ReportRegistry::class)->all();

        $this->assertCount(21, $reports);
        foreach ($reports as $key => $report) {
            $this->get(route($report->route()))->assertOk()->assertSee($report->name);
            $this->assertNotSame('', app(ExportReport::class)->execute($this->officer, $key, $filters), $key);
        }
        $this->get(route('core.workspaces.show', 'reports-hr'))->assertOk()->assertSee('Employee Register')->assertSee('Attendance matrix');
        Livewire::test(ReportPage::class, ['report' => 'employee-register'])->assertSee($this->employee->display_name)
            ->set('search', 'nobody-has-this-name')->assertDontSee($this->employee->display_name);
    }

    public function test_reports_give_no_access_of_their_own(): void
    {
        $filters = ['from' => '2027-03-01', 'to' => '2027-03-05', 'search' => ''];
        $nothing = $this->userWithPermissions('hr.dashboard.view', 'hr.reports.export');
        $this->actingAs($nothing)->withSession($this->freshSession());
        $this->get(route('reports.employee-register'))->assertForbidden();
        $this->get(route('core.workspaces.show', 'reports-hr'))->assertDontSee('Employee Register');
        $this->assertRefused(fn () => app(ExportReport::class)->execute($nothing, 'employee-register', $filters), AuthorizationException::class);

        $viewer = $this->userWithPermissions('hr.employees.view');
        $this->assertRefused(fn () => app(ExportReport::class)->execute($viewer, 'employee-register', $filters), AuthorizationException::class);
        $this->actingAs($viewer)->withSession($this->freshSession());
        $this->get(route('reports.employee-register'))->assertOk();
        $this->get(route('reports.roster'))->assertForbidden();

        $garment = $this->restrictToDivisions($this->hrUser(), 'GARMENT');
        $csv = app(ExportReport::class)->execute($garment, 'employee-register', $filters);
        $this->assertStringNotContainsString($this->employee->employee_code, $csv);
    }
}
