<?php

namespace App\Modules\Reporting\Support;

use App\Models\User;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\Core\Navigation\NavItem;
use App\Modules\Core\Navigation\Workspace;
use App\Modules\Reporting\Livewire\ReportPage;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * Code-based list of reports. Registering one creates its route (/reports/{key}), its permission gate and its link
 * in the Reports workspace under the category. A category appears only while it holds a permitted report.
 */
class ReportRegistry
{
    private const SECTIONS = ['Employee Lifecycle', 'Shifts & Scheduling', 'Attendance', 'Leave', 'Overtime', 'Payroll'];

    /** @var array<string, Report> */
    private array $reports = [];

    public function __construct(private readonly NavigationRegistry $nav) {}

    public function category(string $key, string $label, string $icon, string $description, int $order): void
    {
        $this->nav->registerWorkspace(new Workspace("reports-{$key}", $label, $icon, $description, order: $order, parent: 'reports', sections: self::SECTIONS));
    }

    public function register(Report ...$reports): void
    {
        foreach ($reports as $report) {
            $this->reports[$report->key] = $report;
            Gate::define("report.{$report->key}", fn (User $user) => $report->allows($user));
            Route::middleware(['web', 'auth', 'active', 'session.current', 'password.changed', 'locale', AuthenticateSession::class])
                ->get("/reports/{$report->key}", ReportPage::class)->defaults('report', $report->key)
                ->middleware("can:report.{$report->key}")->name($report->route());
            $this->nav->register(new NavItem('report-'.$report->key, $report->name, 'inbox', $report->route(), "reports-{$report->category}", $report->section,
                $report->module, $report->order, permission: "report.{$report->key}", description: $report->description ?: null));
        }
    }

    public function get(string $key): ?Report
    {
        return $this->reports[$key] ?? null;
    }

    /** @return array<string, Report> */
    public function all(): array
    {
        return $this->reports;
    }
}
