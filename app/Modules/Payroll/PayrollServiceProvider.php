<?php

namespace App\Modules\Payroll;

use App\Models\User;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\Core\Navigation\NavItem;
use App\Modules\Payroll\Livewire as Pages;
use App\Modules\Payroll\Models\Slip;
use App\Modules\Payroll\Services\PayrollDashboard;
use App\Modules\Payroll\Services\PayrollQueries;
use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportRegistry;
use App\Support\PeriodLocks;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/** Payroll: structures, inputs, advances, runs and salary slips. A finalised slip locks its period for other modules. */
class PayrollServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->make(PeriodLocks::class)->register(fn (int $employeeId, string $from, string $to): ?string => Slip::query()
            ->where('employee_id', $employeeId)->where('status', 'finalised')->whereDate('period_start', '<=', $to)->whereDate('period_end', '>=', $from)->exists()
            ? 'Payroll is finalised for this period. Reverse it, or correct it with an item in a later period.' : null);

        foreach (['processing' => Pages\Processing::class, 'run' => Pages\RunPage::class, 'slips' => Pages\Slips::class, 'structures' => Pages\Structures::class,
            'loans' => Pages\Loans::class, 'configuration' => Pages\Configuration::class] as $alias => $class) {
            Livewire::component("payroll.{$alias}", $class);
        }
        Route::middleware('web')->group(__DIR__.'/routes.php');

        $nav = $this->app->make(NavigationRegistry::class);
        $nav->provide('hr-payroll', stats: fn ($user) => app(PayrollDashboard::class)->stats($user), charts: fn ($user) => app(PayrollDashboard::class)->charts($user));
        $nav->provide('hr-config', charts: fn ($user) => app(PayrollDashboard::class)->readiness($user));
        $item = fn (string $key, string $label, string $icon, string $route, int $order, string $permission, string $description, ?string $active = null) => new NavItem(
            $key, $label, $icon, $route, 'hr-payroll', 'Payroll', 'hr', $order, permission: $permission, description: $description, active: $active,
        );
        $nav->register(
            $item('payroll-processing', 'Payroll Processing', 'refresh', 'payroll.runs.index', 10, 'payroll.runs.view', 'Generate, review and finalise a period', 'payroll.runs.*'),
            $item('payroll-slips', 'Salary Slips', 'clipboard', 'payroll.slips.index', 20, 'payroll.slips.view', 'Every slip, ready to print', 'payroll.slips.*'),
            $item('payroll-structures', 'Salary Structures & Assignments', 'columns', 'payroll.structures.index', 30, 'payroll.structures.view', 'Components, formulas and who uses them'),
            $item('payroll-loans', 'Advances & Loans', 'wallet', 'payroll.loans.index', 40, 'payroll.loans.view', 'Recoveries and balances'),
            $item('payroll-configuration', 'Payroll Configuration', 'cog', 'payroll.configuration', 50, 'payroll.settings.view', 'Calculation rules and statutory rates'),
        );

        $reports = $this->app->make(ReportRegistry::class);
        $run = fn (string $method) => fn (User $user, array $filters) => app(PayrollQueries::class)->{$method}($user, $filters);
        $report = fn (string $key, string $name, string $method, string $description, int $order) => new Report(
            $key, $name, 'hr', 'Payroll', 'hr', ['payroll.slips.view'], 'payroll.reports.export', $run($method),
            ['dates', 'division', 'department', 'employee', 'search'], description: $description, maxDays: 366, order: $order,
        );
        $reports->register(
            $report('payroll-register', 'Payroll Register', 'register', 'Finalised slips whose period ends in the dates', 10),
            $report('payroll-by-division', 'Salary Summary by Division', 'byDivision', 'Employer cost allocated to each division', 20),
            $report('payroll-deductions', 'Salary Deduction Summary', 'deductions', 'Deductions by component', 30),
            $report('payroll-contributions', 'Statutory Contribution Summary', 'contributions', 'Employee and employer contributions', 40),
        );
    }
}
