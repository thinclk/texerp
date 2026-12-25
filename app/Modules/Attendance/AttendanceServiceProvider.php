<?php

namespace App\Modules\Attendance;

use App\Modules\Attendance\Livewire as Pages;
use App\Modules\Attendance\Masters\DeviceMaster;
use App\Modules\Attendance\Models\Device;
use App\Modules\Attendance\Policies\DevicePolicy;
use App\Modules\Attendance\Services\AttendanceWorkspaceMetrics;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\Core\Navigation\NavItem;
use App\Modules\Organisation\Masters\Masters;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/** Attendance: raw check-ins, daily processing, exceptions, corrections and verification. Lives in the HR Shifts & Attendance workspace. */
class AttendanceServiceProvider extends ServiceProvider
{
    private const COMPONENTS = [
        'attendance.dashboard' => Pages\Dashboard::class,
        'attendance.records.index' => Pages\Records::class,
        'attendance.records.show' => Pages\RecordPage::class,
        'attendance.checkins.index' => Pages\Checkins::class,
        'attendance.imports.index' => Pages\ImportPage::class,
        'attendance.processing.index' => Pages\Processing::class,
        'attendance.exceptions.index' => Pages\Exceptions::class,
        'attendance.corrections.index' => Pages\Corrections::class,
        'attendance.reports.index' => Pages\Reports::class,
        'attendance.settings.index' => Pages\SettingsPage::class,
        'attendance.device-mappings' => Pages\DeviceMappingsPanel::class,
    ];

    public function boot(): void
    {
        Gate::policy(Device::class, DevicePolicy::class);
        Masters::register(DeviceMaster::class);
        foreach (self::COMPONENTS as $alias => $class) {
            Livewire::component($alias, $class);
        }
        Route::middleware('web')->group(__DIR__.'/routes.php');
        $this->registerNavigation($this->app->make(NavigationRegistry::class));
    }

    private function registerNavigation(NavigationRegistry $nav): void
    {
        $metrics = fn (): AttendanceWorkspaceMetrics => app(AttendanceWorkspaceMetrics::class);
        $nav->provide('hr', stats: fn ($user) => $metrics()->summary($user));
        $nav->provide('hr-time', stats: fn ($user) => $metrics()->today($user), charts: fn ($user) => $metrics()->charts($user));

        $item = fn (string $key, string $label, string $icon, string $route, int $order, string $permission, string $description, ?string $active = null) => new NavItem(
            $key, $label, $icon, $route, 'hr-time', 'Attendance', 'hr', $order, permission: $permission, description: $description, active: $active,
        );

        $nav->register(
            $item('att-dashboard', 'Attendance Dashboard', 'monitor', 'attendance.dashboard', 10, 'attendance.dashboard.view', 'Who is expected, present, late or missing'),
            $item('att-daily', 'Daily Attendance', 'columns', 'attendance.records.index', 20, 'attendance.records.view', 'Processed attendance, review and verification', 'attendance.records.*'),
            $item('att-checkins', 'Employee Check-ins', 'clipboard', 'attendance.checkins.index', 30, 'attendance.checkins.view', 'Raw device, file and manual punches', 'attendance.checkins.*'),
            $item('att-processing', 'Attendance Processing', 'refresh', 'attendance.processing.index', 40, 'attendance.records.process', 'Preview and process a date range'),
            $item('att-exceptions', 'Attendance Exceptions', 'alert', 'attendance.exceptions.index', 50, 'attendance.exceptions.view', 'Missing punches and other items to review'),
            $item('att-corrections', 'Attendance Corrections', 'pencil', 'attendance.corrections.index', 60, 'attendance.corrections.view', 'Requests, approval and history'),
            $item('att-devices', 'Attendance Devices', 'key', 'attendance.devices.index', 70, 'attendance.devices.view', 'Sources and employee identifiers', 'attendance.devices.*'),
            $item('att-reports', 'Attendance Reports', 'inbox', 'attendance.reports.index', 80, 'attendance.reports.view', 'Daily, monthly, matrix and exception reports'),
            new NavItem('att-settings', 'Attendance Settings', 'cog', 'attendance.settings.index', 'hr-config', 'Time & Attendance', 'hr', 20, permission: 'attendance.settings.view', description: 'Self-approval, data completeness, duplicates'),
        );
    }
}
