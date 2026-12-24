<?php

namespace App\Modules\HR;

use App\Models\User;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\Core\Navigation\NavItem;
use App\Modules\Core\Navigation\Workspace;
use App\Modules\HR\Console\ApplyTransfersCommand;
use App\Modules\HR\Livewire as Components;
use App\Modules\HR\Masters\DocumentTypeMaster;
use App\Modules\HR\Masters\EmployeeGradeMaster;
use App\Modules\HR\Masters\EmploymentTypeMaster;
use App\Modules\HR\Masters\SalaryCalculationTypeMaster;
use App\Modules\HR\Masters\SalaryComponentMaster;
use App\Modules\HR\Models\DocumentType;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeGrade;
use App\Modules\HR\Models\EmploymentType;
use App\Modules\HR\Models\SalaryCalculationType;
use App\Modules\HR\Models\SalaryComponent;
use App\Modules\HR\Policies\EmployeePolicy;
use App\Modules\HR\Policies\HrMasterPolicy;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\HrDashboard;
use App\Modules\HR\Services\HrSettings;
use App\Modules\HR\Services\NumberingService;
use App\Modules\Organisation\Masters\Masters;
use App\Modules\Organisation\Services\AccessScope;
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
        foreach (self::COMPONENTS as $alias => $class) {
            Livewire::component($alias, $class);
        }

        Route::middleware('web')->group(__DIR__.'/routes.php');
        $this->app->booted(fn () => $this->app->make(Schedule::class)->command('hr:apply-transfers')->dailyAt('00:10')->withoutOverlapping());

        $this->registerNavigation($this->app->make(NavigationRegistry::class));
    }

    private function registerNavigation(NavigationRegistry $nav): void
    {
        $nav->registerWorkspace(new Workspace(
            'hr', 'Human Resources', 'users', 'Employees, employment lifecycle and HR configuration', order: 100, route: 'hr.dashboard',
            sections: ['Employee Management', 'HR Configuration'], permission: 'hr.dashboard.view',
            stats: fn ($user) => app(HrDashboard::class)->stats($user),
        ));

        $ws = 'hr';
        $em = 'Employee Management';
        $cfg = 'HR Configuration';
        $nav->register(
            new NavItem('hr-employees', 'Employees', 'users', 'hr.employees.index', $ws, $em, 'hr', 10, permission: 'hr.employees.view', description: 'Employee records, codes and employment details', active: 'hr.employees.*'),
            new NavItem('hr-confirmations', 'Employment Confirmations', 'check-circle', 'hr.confirmations.index', $ws, $em, 'hr', 20, permission: 'hr.confirmations.view', description: 'Upcoming, overdue and completed confirmations', active: 'hr.confirmations.*'),
            new NavItem('hr-transfers', 'Employee Transfers', 'refresh', 'hr.transfers.index', $ws, $em, 'hr', 30, permission: 'hr.transfers.view', description: 'Permanent moves between sections, departments and divisions', active: 'hr.transfers.*'),
            new NavItem('hr-assignments', 'Temporary Assignments', 'clipboard', 'hr.assignments.index', $ws, $em, 'hr', 40, permission: 'hr.assignments.view', description: 'Short-term work in another division or section', active: 'hr.assignments.*'),
            new NavItem('hr-documents', 'Employee Documents', 'clipboard', 'hr.documents.index', $ws, $em, 'hr', 50, permission: 'hr.documents.view', description: 'Private employee files and their expiry', active: 'hr.documents.*'),

            new NavItem('hr-employment-types', 'Employment Types', 'clipboard', 'hr.employment-types.index', $ws, $cfg, 'hr', 10, permission: 'hr.masters.view', description: 'Full-time, contract, piecework and more', active: 'hr.employment-types.*'),
            new NavItem('hr-grades', 'Employee Grades', 'columns', 'hr.employee-grades.index', $ws, $cfg, 'hr', 20, permission: 'hr.masters.view', description: 'Configurable grade levels', active: 'hr.employee-grades.*'),
            new NavItem('hr-salary-types', 'Salary Calculation Types', 'clipboard', 'hr.salary-calculation-types.index', $ws, $cfg, 'hr', 30, permission: 'hr.masters.view', description: 'Monthly, daily, hourly, piece rate and more', active: 'hr.salary-calculation-types.*'),
            new NavItem('hr-salary-components', 'Salary Components', 'columns', 'hr.salary-components.index', $ws, $cfg, 'hr', 40, permission: 'hr.masters.view', description: 'Allowances and deductions', active: 'hr.salary-components.*'),
            new NavItem('hr-document-types', 'Document Types', 'clipboard', 'hr.document-types.index', $ws, $cfg, 'hr', 50, permission: 'hr.masters.view', description: 'NIC, contracts, certificates and more', active: 'hr.document-types.*'),
            new NavItem('hr-numbering', 'Numbering Series', 'key', 'hr.numbering.index', $ws, $cfg, 'hr', 60, permission: 'hr.numbering.view', description: 'Employee code and EPF number formats and counters'),
            new NavItem('hr-settings', 'HR Settings', 'cog', 'hr.settings.index', $ws, $cfg, 'hr', 70, permission: 'hr.settings.view', description: 'Confirmation period and reminders'),
        );
    }
}
