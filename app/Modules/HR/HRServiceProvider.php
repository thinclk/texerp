<?php

namespace App\Modules\HR;

use App\Models\User;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\Core\Navigation\NavItem;
use App\Modules\Core\Navigation\Workspace;
use App\Modules\HR\Console\ApplyTransfersCommand;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Livewire as Components;
use App\Modules\HR\Masters\DocumentTypeMaster;
use App\Modules\HR\Masters\EmployeeGradeMaster;
use App\Modules\HR\Masters\EmploymentTypeMaster;
use App\Modules\HR\Masters\HolidayListMaster;
use App\Modules\HR\Masters\SalaryCalculationTypeMaster;
use App\Modules\HR\Masters\SalaryComponentMaster;
use App\Modules\HR\Masters\ShiftTypeMaster;
use App\Modules\HR\Masters\WorkingCalendarMaster;
use App\Modules\HR\Masters\WorkingTimeRuleMaster;
use App\Modules\HR\Models\DocumentType;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeGrade;
use App\Modules\HR\Models\EmploymentType;
use App\Modules\HR\Models\HolidayList;
use App\Modules\HR\Models\SalaryCalculationType;
use App\Modules\HR\Models\SalaryComponent;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Models\WorkingCalendar;
use App\Modules\HR\Models\WorkingTimeRule;
use App\Modules\HR\Policies\EmployeePolicy;
use App\Modules\HR\Policies\HolidayListPolicy;
use App\Modules\HR\Policies\HrMasterPolicy;
use App\Modules\HR\Policies\ShiftTypePolicy;
use App\Modules\HR\Policies\WorkingCalendarPolicy;
use App\Modules\HR\Policies\WorkingTimeRulePolicy;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\HrDashboard;
use App\Modules\HR\Services\HrReports;
use App\Modules\HR\Services\HrSettings;
use App\Modules\HR\Services\NumberingService;
use App\Modules\Organisation\Masters\Masters;
use App\Modules\Organisation\Services\AccessScope;
use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/** Human Resources: HR masters, employees, employment lifecycle, compensation, documents. Owns its data; registers its workspace and links. */
class HRServiceProvider extends ServiceProvider
{
    private const COMPONENTS = [
        'hr.employees.index' => Components\Employees\Index::class,
        'hr.employees.show' => Components\Employees\Show::class,
        'hr.employees.compensation' => Components\Employees\CompensationPanel::class,
        'hr.employees.banking' => Components\Employees\BankingPanel::class,
        'hr.employees.documents' => Components\Employees\DocumentsPanel::class,
        'hr.employees.history' => Components\Employees\HistoryPanel::class,
        'hr.confirmations.index' => Components\Confirmations::class,
        'hr.transfers.index' => Components\Transfers::class,
        'hr.assignments.index' => Components\Assignments::class,
        'hr.documents.index' => Components\Documents::class,
        'hr.numbering.index' => Components\NumberingSeriesPage::class,
        'hr.settings.index' => Components\SettingsPage::class,
        'hr.employees.schedule' => Components\Employees\SchedulePanel::class,
        'hr.scheduling.breaks' => Components\Scheduling\BreaksPanel::class,
        'hr.scheduling.calendar-assignments' => Components\Scheduling\CalendarAssignmentsPanel::class,
        'hr.scheduling.holidays' => Components\Scheduling\HolidaysPanel::class,
        'hr.shift-assignments.index' => Components\Scheduling\ShiftAssignments::class,
        'hr.roster.index' => Components\Scheduling\Roster::class,
    ];

    public function register(): void
    {
        $this->app->singleton(HrSettings::class);
        $this->app->singleton(NumberingService::class);
        $this->app->singleton(EmployeeAccess::class);
        $this->app->singleton(HrDashboard::class);
        $this->commands([ApplyTransfersCommand::class]);
    }

    public function boot(): void
    {
        Gate::policy(Employee::class, EmployeePolicy::class);
        // The global Activity Log may include HR events only for people who can see every employee.
        Gate::define('hr.audit.view', fn (User $user) => $user->can('hr.employees.view') && $this->app->make(AccessScope::class)->isUnrestricted($user));
        foreach ([EmploymentType::class, SalaryCalculationType::class, EmployeeGrade::class, SalaryComponent::class, DocumentType::class] as $model) {
            Gate::policy($model, HrMasterPolicy::class);
        }
        foreach ([EmploymentTypeMaster::class, SalaryCalculationTypeMaster::class, EmployeeGradeMaster::class, SalaryComponentMaster::class, DocumentTypeMaster::class] as $master) {
            Masters::register($master);
        }
        foreach ([
            ShiftType::class => [ShiftTypePolicy::class, ShiftTypeMaster::class],
            WorkingTimeRule::class => [WorkingTimeRulePolicy::class, WorkingTimeRuleMaster::class],
            WorkingCalendar::class => [WorkingCalendarPolicy::class, WorkingCalendarMaster::class],
            HolidayList::class => [HolidayListPolicy::class, HolidayListMaster::class],
        ] as $model => [$policy, $master]) {
            Gate::policy($model, $policy);
            Masters::register($master);
        }
        foreach (self::COMPONENTS as $alias => $class) {
            Livewire::component($alias, $class);
        }

        Route::middleware('web')->group(__DIR__.'/routes.php');
        $this->app->booted(fn () => $this->app->make(Schedule::class)->command('hr:apply-transfers')->dailyAt('00:10')->withoutOverlapping());

        $this->registerNavigation($this->app->make(NavigationRegistry::class));
        $this->registerReports($this->app->make(ReportRegistry::class));
    }

    private function registerReports(ReportRegistry $reports): void
    {
        $run = fn (string $method) => fn (User $user, array $filters) => app(HrReports::class)->{$method}($user, $filters);
        $report = fn (string $key, string $name, string $section, string $permission, string $method, array $filters, string $description, int $order, array $statuses = [], int $maxDays = 92) => new Report(
            $key, $name, 'hr', $section, 'hr', [$permission], 'hr.reports.export', $run($method), $filters, $statuses, $description, $maxDays, $order,
        );
        $who = ['division', 'department', 'search'];

        $reports->register(
            $report('employee-register', 'Employee Register', 'Employee Lifecycle', 'hr.employees.view', 'register', [...$who, 'status'], 'Employees with their organisation details', 10,
                collect(EmploymentStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()),
            $report('headcount', 'Headcount', 'Employee Lifecycle', 'hr.employees.view', 'headcount', $who, 'Active employees by division and department', 20),
            $report('confirmations-due', 'Confirmations Due', 'Employee Lifecycle', 'hr.confirmations.view', 'confirmationsDue', ['dates', ...$who], 'Temporary employees due for confirmation by the end date', 30),
            $report('shift-assignments', 'Shift Assignments', 'Shifts & Scheduling', 'hr.shift-assignments.view', 'shiftAssignments', ['dates', ...$who, 'employee'], 'Default shifts in force during a period', 10),
            $report('roster', 'Shift Roster', 'Shifts & Scheduling', 'hr.roster.view', 'roster', ['dates', ...$who, 'employee'], 'Planned schedule day by day, up to 31 days', 20, maxDays: 31),
        );
    }

    private function registerNavigation(NavigationRegistry $nav): void
    {
        // The overview plus its sub-workspaces. Attendance (its own module) registers into hr-time and hr-config.
        $dash = fn (): HrDashboard => app(HrDashboard::class);
        $nav->registerWorkspace(
            new Workspace('hr', 'Human Resources', 'users', 'Management overview of people, attendance and HR areas', order: 100, route: 'hr.dashboard',
                permission: 'hr.dashboard.view', stats: fn ($user) => $dash()->overview($user), charts: fn ($user) => $dash()->headcountCharts($user)),
            new Workspace('hr-lifecycle', 'Employee Lifecycle', 'users', 'Employees, confirmations, transfers, assignments and documents', order: 10, parent: 'hr',
                sections: ['Employee Management'], stats: fn ($user) => $dash()->lifecycle($user), charts: fn ($user) => $dash()->lifecycleCharts($user)),
            new Workspace('hr-time', 'Shifts & Attendance', 'clock', 'Planned schedules and what was actually recorded', order: 20, parent: 'hr',
                sections: ['Scheduling', 'Attendance']),
            new Workspace('hr-leave', 'Leave & Overtime', 'calendar', 'Leave requests, balances and overtime approval', order: 30, parent: 'hr', sections: ['Leave', 'Overtime']),
            new Workspace('hr-payroll', 'Payroll', 'wallet', 'Salary runs, slips, structures and recoveries', order: 40, parent: 'hr', sections: ['Payroll']),
            new Workspace('hr-config', 'HR Configuration', 'cog', 'Types, grades, pay components, numbering and rules', order: 50, parent: 'hr',
                sections: ['Employment', 'Pay', 'Time & Attendance', 'General'], charts: fn ($user) => $dash()->readiness($user)),
        );

        $ws = 'hr-time';
        $time = 'Scheduling';
        $em = 'Employee Management';
        $nav->register(
            new NavItem('hr-shift-types', 'Shift Types', 'clipboard', 'hr.shift-types.index', $ws, $time, 'hr', 10, permission: 'hr.shift-types.view', description: 'Shift hours and breaks', active: 'hr.shift-types.*'),
            new NavItem('hr-calendars', 'Working Calendars', 'columns', 'hr.working-calendars.index', $ws, $time, 'hr', 20, permission: 'hr.working-calendars.view', description: 'Weekly working days and who follows them', active: 'hr.working-calendars.*'),
            new NavItem('hr-holidays', 'Holiday Lists', 'clipboard', 'hr.holiday-lists.index', $ws, $time, 'hr', 30, permission: 'hr.holiday-lists.view', description: 'Public and company holidays by year', active: 'hr.holiday-lists.*'),
            new NavItem('hr-shift-assignments', 'Shift Assignments', 'users', 'hr.shift-assignments.index', $ws, $time, 'hr', 40, permission: 'hr.shift-assignments.view', description: 'Default shift of each employee', active: 'hr.shift-assignments.*'),
            new NavItem('hr-roster', 'Shift Roster', 'columns', 'hr.roster.index', $ws, $time, 'hr', 50, permission: 'hr.roster.view', description: 'Weekly and monthly schedule, overrides and holiday work', active: 'hr.roster.*'),
            new NavItem('hr-time-rules', 'Working Time Rules', 'cog', 'hr.working-time-rules.index', 'hr-config', 'Time & Attendance', 'hr', 10, permission: 'hr.working-time-rules.view', description: 'Grace periods and recognition windows', active: 'hr.working-time-rules.*'),
        );
        $nav->register(
            new NavItem('hr-new-employee', 'New Employee', 'plus', 'hr.employees.create', 'hr-lifecycle', order: 5, permission: 'hr.employees.create', shortcut: true),
            new NavItem('hr-employees', 'Employees', 'users', 'hr.employees.index', 'hr-lifecycle', $em, 'hr', 10, permission: 'hr.employees.view', description: 'Employee records, codes and employment details', active: 'hr.employees.*'),
            new NavItem('hr-confirmations', 'Employment Confirmations', 'check-circle', 'hr.confirmations.index', 'hr-lifecycle', $em, 'hr', 20, permission: 'hr.confirmations.view', description: 'Upcoming, overdue and completed confirmations', active: 'hr.confirmations.*'),
            new NavItem('hr-transfers', 'Employee Transfers', 'refresh', 'hr.transfers.index', 'hr-lifecycle', $em, 'hr', 30, permission: 'hr.transfers.view', description: 'Permanent moves between sections, departments and divisions', active: 'hr.transfers.*'),
            new NavItem('hr-assignments', 'Temporary Assignments', 'clipboard', 'hr.assignments.index', 'hr-lifecycle', $em, 'hr', 40, permission: 'hr.assignments.view', description: 'Short-term work in another division or section', active: 'hr.assignments.*'),
            new NavItem('hr-documents', 'Employee Documents', 'clipboard', 'hr.documents.index', 'hr-lifecycle', $em, 'hr', 50, permission: 'hr.documents.view', description: 'Private employee files and their expiry', active: 'hr.documents.*'),

            new NavItem('hr-employment-types', 'Employment Types', 'clipboard', 'hr.employment-types.index', 'hr-config', 'Employment', 'hr', 10, permission: 'hr.masters.view', description: 'Full-time, contract, piecework and more', active: 'hr.employment-types.*'),
            new NavItem('hr-grades', 'Employee Grades', 'columns', 'hr.employee-grades.index', 'hr-config', 'Employment', 'hr', 20, permission: 'hr.masters.view', description: 'Configurable grade levels', active: 'hr.employee-grades.*'),
            new NavItem('hr-salary-types', 'Salary Calculation Types', 'clipboard', 'hr.salary-calculation-types.index', 'hr-config', 'Pay', 'hr', 10, permission: 'hr.masters.view', description: 'Monthly, daily, hourly, piece rate and more', active: 'hr.salary-calculation-types.*'),
            new NavItem('hr-salary-components', 'Salary Components', 'columns', 'hr.salary-components.index', 'hr-config', 'Pay', 'hr', 20, permission: 'hr.masters.view', description: 'Allowances and deductions', active: 'hr.salary-components.*'),
            new NavItem('hr-document-types', 'Document Types', 'clipboard', 'hr.document-types.index', 'hr-config', 'Employment', 'hr', 30, permission: 'hr.masters.view', description: 'NIC, contracts, certificates and more', active: 'hr.document-types.*'),
            new NavItem('hr-numbering', 'Numbering Series', 'key', 'hr.numbering.index', 'hr-config', 'Employment', 'hr', 40, permission: 'hr.numbering.view', description: 'Employee code and EPF number formats and counters'),
            new NavItem('hr-settings', 'HR Settings', 'cog', 'hr.settings.index', 'hr-config', 'General', 'hr', 10, permission: 'hr.settings.view', description: 'Confirmation period and reminders'),
        );
    }
}
