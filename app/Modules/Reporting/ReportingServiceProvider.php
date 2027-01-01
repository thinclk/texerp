<?php

namespace App\Modules\Reporting;

use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\Core\Navigation\Workspace;
use App\Modules\Reporting\Livewire\ReportPage;
use App\Modules\Reporting\Support\ReportRegistry;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/** Reports: one workspace, one page for every registered report. Business modules own the queries. */
class ReportingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ReportRegistry::class);
    }

    public function boot(): void
    {
        Livewire::component('reporting.report', ReportPage::class);
        $this->app->make(NavigationRegistry::class)->registerWorkspace(new Workspace('reports', 'Reports', 'inbox', 'Operational reports you can view and export', order: 800));
        $this->app->make(ReportRegistry::class)->category('hr', 'Human Resources', 'users', 'Employee, scheduling, attendance, leave, overtime and payroll reports', 10);
    }
}
