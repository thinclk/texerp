<?php

namespace App\Modules\Organisation;

use App\Modules\Core\Events\UserCreated;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\Core\Navigation\NavItem;
use App\Modules\Organisation\Listeners\InheritCreatorAccessScope;
use App\Modules\Organisation\Livewire\AccessIndex;
use App\Modules\Organisation\Livewire\CompanyRecord;
use App\Modules\Organisation\Livewire\MasterIndex;
use App\Modules\Organisation\Livewire\MasterRecord;
use App\Modules\Organisation\Livewire\UserAccessPanel;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\CostCentre;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\Designation;
use App\Modules\Organisation\Models\FinancialYear;
use App\Modules\Organisation\Models\Location;
use App\Modules\Organisation\Models\OperationalSection;
use App\Modules\Organisation\Models\UserAccessScope;
use App\Modules\Organisation\Policies\AccessScopePolicy;
use App\Modules\Organisation\Policies\BusinessDivisionPolicy;
use App\Modules\Organisation\Policies\CompanyPolicy;
use App\Modules\Organisation\Policies\CostCentrePolicy;
use App\Modules\Organisation\Policies\DepartmentPolicy;
use App\Modules\Organisation\Policies\DesignationPolicy;
use App\Modules\Organisation\Policies\FinancialYearPolicy;
use App\Modules\Organisation\Policies\LocationPolicy;
use App\Modules\Organisation\Policies\OperationalSectionPolicy;
use App\Modules\Organisation\Services\AccessScope;
use App\Modules\Organisation\Services\CompanySettings;
use App\Modules\Organisation\Services\FinancialYearResolver;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * Organisation module: company, locations, divisions, sections, departments, designations, cost
 * centres, financial years and user access scopes. The module owns its data and rules and only
 * *registers* where its pages appear (workspace "administration"); the grouping lives in the
 * navigation registry, not in the module's code.
 */
class OrganisationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CompanySettings::class);
        $this->app->singleton(AccessScope::class);
        $this->app->singleton(FinancialYearResolver::class);
    }

    public function boot(): void
    {
        foreach ([
            Company::class => CompanyPolicy::class,
            Location::class => LocationPolicy::class,
            BusinessDivision::class => BusinessDivisionPolicy::class,
            OperationalSection::class => OperationalSectionPolicy::class,
            Department::class => DepartmentPolicy::class,
            Designation::class => DesignationPolicy::class,
            CostCentre::class => CostCentrePolicy::class,
            FinancialYear::class => FinancialYearPolicy::class,
            UserAccessScope::class => AccessScopePolicy::class,
        ] as $model => $policy) {
            Gate::policy($model, $policy);
        }

        Event::listen(UserCreated::class, [InheritCreatorAccessScope::class, 'handle']);

        Livewire::component('org.master-index', MasterIndex::class);
        Livewire::component('org.master-record', MasterRecord::class);
        Livewire::component('org.company', CompanyRecord::class);
        Livewire::component('org.access-index', AccessIndex::class);
        Livewire::component('org.user-access', UserAccessPanel::class);

        Route::middleware('web')->group(__DIR__.'/routes.php');

        $this->registerNavigation($this->app->make(NavigationRegistry::class));
    }

    private function registerNavigation(NavigationRegistry $nav): void
    {
        $ws = 'administration';
        $nav->register(
            new NavItem('org-access', 'User Access', 'users', 'org.access.index', $ws, 'Access Management', 'organisation', 30, permission: 'org.access-scopes.manage', description: 'Which divisions and departments each user may work with'),

            new NavItem('org-company', 'Company', 'home', 'org.company.show', $ws, 'Organisation', 'organisation', 10, permission: 'org.company.view', description: 'Legal details, currency and financial-year rule'),
            new NavItem('org-locations', 'Factory Locations', 'cog', 'org.locations.index', $ws, 'Organisation', 'organisation', 20, permission: 'org.locations.view', description: 'Factories and branches', active: 'org.locations.*'),
            new NavItem('org-divisions', 'Business Divisions', 'shield', 'org.divisions.index', $ws, 'Organisation', 'organisation', 30, permission: 'org.divisions.view', description: 'Socks (Knit), Garment and Shared Operations', active: 'org.divisions.*'),
            new NavItem('org-sections', 'Operational Sections', 'clipboard', 'org.sections.index', $ws, 'Organisation', 'organisation', 40, permission: 'org.sections.view', description: 'Production and support areas of each factory', active: 'org.sections.*'),
            new NavItem('org-departments', 'Departments', 'users', 'org.departments.index', $ws, 'Organisation', 'organisation', 50, permission: 'org.departments.view', description: 'Departmental hierarchy', active: 'org.departments.*'),
            new NavItem('org-designations', 'Designations', 'user', 'org.designations.index', $ws, 'Organisation', 'organisation', 60, permission: 'org.designations.view', description: 'Job titles', active: 'org.designations.*'),
            new NavItem('org-cost-centres', 'Cost Centres', 'columns', 'org.cost-centres.index', $ws, 'Organisation', 'organisation', 70, permission: 'org.cost-centres.view', description: 'Cost-centre hierarchy for reporting', active: 'org.cost-centres.*'),

            new NavItem('org-financial-years', 'Financial Years', 'clipboard', 'org.financial-years.index', $ws, 'System Management', 'organisation', 30, permission: 'org.financial-years.view', description: 'Year boundaries and open / closed state', active: 'org.financial-years.*'),
        );
    }
}
