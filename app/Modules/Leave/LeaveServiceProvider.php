<?php

namespace App\Modules\Leave;

use App\Models\User;
use App\Modules\Attendance\Support\LeaveSource;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\Core\Navigation\NavItem;
use App\Modules\Leave\Livewire as Pages;
use App\Modules\Leave\Masters\LeaveTypeMaster;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Policies\LeaveTypePolicy;
use App\Modules\Leave\Services\ApprovedLeave;
use App\Modules\Leave\Services\LeaveDashboard;
use App\Modules\Leave\Services\LeaveReports;
use App\Modules\Organisation\Masters\Masters;
use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportRegistry;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/** Leave: types and policies, requests and approval, balances. Lives in the HR Leave & Overtime workspace. */
class LeaveServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LeaveSource::class, ApprovedLeave::class);
    }

    public function boot(): void
    {
        Gate::policy(LeaveType::class, LeaveTypePolicy::class);
        Gate::define('leave.requests.access', fn (User $user) => $user->canAny(['leave.requests.view', 'leave.self.use']));
        Masters::register(LeaveTypeMaster::class);
        Livewire::component('leave.management', Pages\Management::class);
        Livewire::component('leave.balances', Pages\Balances::class);
        Livewire::component('leave.configuration', Pages\Configuration::class);
        Route::middleware('web')->group(__DIR__.'/routes.php');
        $this->registerNavigation($this->app->make(NavigationRegistry::class));
        $this->registerReports($this->app->make(ReportRegistry::class));
    }

    private function registerNavigation(NavigationRegistry $nav): void
    {
        $dash = fn (): LeaveDashboard => app(LeaveDashboard::class);
        $nav->provide('hr', stats: fn ($user) => $dash()->onLeaveToday($user));
        $nav->provide('hr-leave', stats: fn ($user) => $dash()->stats($user), charts: fn ($user) => $dash()->charts($user));
        $nav->provide('hr-config', charts: fn ($user) => $dash()->readiness($user));

        $item = fn (string $key, string $label, string $icon, string $route, int $order, string $permission, string $description, ?string $active = null) => new NavItem(
            $key, $label, $icon, $route, 'hr-leave', 'Leave', 'hr', $order, permission: $permission, description: $description, active: $active,
        );
        $nav->register(
            $item('leave-management', 'Leave Management', 'clipboard', 'leave.requests.index', 10, 'leave.requests.access', 'Requests, approvals and history'),
            $item('leave-balances', 'Leave Calendar & Balances', 'calendar', 'leave.balances.index', 20, 'leave.balances.view', 'Who is away, and what is left'),
            $item('leave-configuration', 'Leave Configuration', 'cog', 'leave.configuration', 30, 'leave.settings.view', 'Leave types, entitlements and rules', 'leave.leave-types.*'),
        );
    }

    private function registerReports(ReportRegistry $reports): void
    {
        $run = fn (string $method) => fn (User $user, array $filters) => app(LeaveReports::class)->{$method}($user, $filters);
        $who = ['dates', 'division', 'department', 'employee', 'search'];
        $reports->register(
            new Report('leave-balance', 'Leave Balance', 'hr', 'Leave', 'hr', ['leave.balances.view'], 'leave.reports.export', $run('balances'), $who,
                description: 'Balances of the leave year containing the end date', order: 10, maxDays: 366),
            new Report('leave-history', 'Leave History', 'hr', 'Leave', 'hr', ['leave.requests.view'], 'leave.reports.export', $run('history'), [...$who, 'status'], LeaveRequest::STATUSES,
                description: 'Requests overlapping a period', order: 20, maxDays: 366),
        );
    }
}
