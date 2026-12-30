<?php

namespace App\Modules\Overtime;

use App\Models\User;
use App\Modules\Attendance\Events\AttendanceRecordRevised;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\Core\Navigation\NavItem;
use App\Modules\Organisation\Masters\Masters;
use App\Modules\Overtime\Listeners\FlagChangedOvertime;
use App\Modules\Overtime\Livewire\Management;
use App\Modules\Overtime\Masters\OvertimeRuleMaster;
use App\Modules\Overtime\Models\OvertimeRule;
use App\Modules\Overtime\Policies\OvertimeRulePolicy;
use App\Modules\Overtime\Services\OvertimeQueries;
use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportRegistry;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/** Overtime: detection from processed attendance, approval and reports. Shares the Leave & Overtime workspace. */
class OvertimeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(OvertimeRule::class, OvertimeRulePolicy::class);
        Masters::register(OvertimeRuleMaster::class);
        Event::listen(AttendanceRecordRevised::class, FlagChangedOvertime::class);
        Livewire::component('overtime.management', Management::class);
        Route::middleware('web')->group(__DIR__.'/routes.php');

        $nav = $this->app->make(NavigationRegistry::class);
        $nav->provide('hr-leave', charts: fn ($user) => app(OvertimeQueries::class)->approvals($user));
        $nav->provide('hr-config', charts: fn ($user) => app(OvertimeQueries::class)->readiness($user));
        $nav->register(
            new NavItem('overtime-management', 'Overtime Management', 'clock', 'overtime.claims.index', 'hr-leave', 'Overtime', 'hr', 10, permission: 'overtime.claims.view', description: 'Detected, pending and approved overtime'),
            new NavItem('overtime-rules', 'Overtime Rules', 'cog', 'overtime.overtime-rules.index', 'hr-leave', 'Overtime', 'hr', 20, permission: 'overtime.rules.view', description: 'Minimums, rounding and rates by date', active: 'overtime.overtime-rules.*'),
        );

        $reports = $this->app->make(ReportRegistry::class);
        $run = fn (string $method) => fn (User $user, array $filters) => app(OvertimeQueries::class)->{$method}($user, $filters);
        $who = ['dates', 'division', 'department', 'employee', 'search'];
        $reports->register(
            new Report('overtime-monthly', 'Monthly Overtime', 'hr', 'Overtime', 'hr', ['overtime.claims.view'], 'overtime.reports.export', $run('monthly'), $who, description: 'Approved and waiting time per employee', order: 10),
            new Report('overtime-approved', 'Approved Overtime', 'hr', 'Overtime', 'hr', ['overtime.claims.view'], 'overtime.reports.export', $run('approved'), $who, description: 'Every approved claim', order: 20),
        );
    }
}
