<?php

namespace App\Modules\HR\Services;

use App\Models\User;
use App\Modules\HR\Enums\EmploymentCategory;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\CalendarAssignment;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\HolidayList;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Models\WorkingCalendar;
use App\Modules\Organisation\Models\BusinessDivision;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Figures of the HR workspace. Every number is computed from the employees the viewer may see (division AND
 * department scope in the query) and only shown if the viewer holds the permission of the area it describes.
 */
class HrDashboard
{
    public function __construct(private readonly HrSettings $settings, private readonly EmployeeAccess $access) {}

    /** Active employees, with the employment categories inside the same card. @return list<array<string, mixed>> */
    public function overview(User $user): array
    {
        if (! $user->can('hr.employees.view')) {
            return [];
        }
        $categories = $this->activeByCategory($user);

        return [[
            'label' => 'Active employees', 'value' => array_sum($categories), 'route' => 'hr.employees.index',
            'hint' => 'Permanent '.$categories[EmploymentCategory::Permanent->value].' · Temporary '.$categories[EmploymentCategory::Temporary->value],
        ]];
    }

    /** @return list<array<string, mixed>> */
    public function lifecycle(User $user): array
    {
        if (! $user->can('hr.employees.view')) {
            return [];
        }

        return [...$this->overview($user), [
            'label' => 'New hires this month', 'route' => 'hr.employees.index',
            'value' => Employee::query()->visibleTo($user)->whereDate('date_of_joining', '>=', today()->startOfMonth())
                ->whereDate('date_of_joining', '<=', today()->endOfMonth())->count(),
        ]];
    }

    /** @return list<array<string, mixed>> */
    public function headcountCharts(User $user): array
    {
        if (! $user->can('hr.employees.view')) {
            return [];
        }

        return [['type' => 'bars', 'title' => 'Workforce by division', 'items' => array_map(
            fn (array $row) => ['label' => $row['name'], 'value' => $row['count']], $this->byDivision($user))]];
    }

    /** @return list<array<string, mixed>> */
    public function lifecycleCharts(User $user): array
    {
        if (! $user->can('hr.employees.view')) {
            return [];
        }
        $categories = $this->activeByCategory($user);
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = today()->startOfMonth()->subMonths($i);
            // A future date (a notice period still running) is not counted yet.
            $end = $month->copy()->endOfMonth()->min(today());
            $count = fn (string $column) => Employee::query()->visibleTo($user)->whereDate($column, '>=', $month)->whereDate($column, '<=', $end)->count();
            // Departures rely on the last working date recorded when someone is marked as having left.
            $months[] = ['label' => $month->format('M'), 'values' => [$count('date_of_joining'), $count('last_working_date')]];
        }

        return [
            ['type' => 'donut', 'title' => 'Employment category', 'empty' => 'No active employees.', 'items' => array_map(
                fn (EmploymentCategory $c) => ['label' => $c->label(), 'value' => $categories[$c->value]], EmploymentCategory::cases())],
            ['type' => 'bars', 'title' => 'Employees by department', 'items' => array_map(
                fn (array $r) => ['label' => $r['department'], 'value' => $r['total']], $this->departmentBreakdown($user)['rows'])],
            ['type' => 'columns', 'title' => 'Joining and departures, last 6 months', 'points' => $months, 'empty' => 'None recorded in this period.',
                'series' => [['name' => 'Joined', 'tone' => 'brand'], ['name' => 'Left', 'tone' => 'danger']]],
        ];
    }

    /** Whether the scheduling set-up payroll and attendance depend on exists. @return list<array<string, mixed>> */
    public function readiness(User $user): array
    {
        $items = [];
        $item = function (string $label, bool $ready, string $route, string $missing = 'Not set up') use (&$items) {
            $items[] = ['label' => $label, 'value' => $ready ? 'Ready' : $missing, 'route' => $route, 'tone' => $ready ? 'success' : 'warning'];
        };
        if ($user->can('hr.shift-types.view')) {
            $item('Shift types', ShiftType::query()->where('is_active', true)->exists(), 'hr.shift-types.index');
        }
        if ($user->can('hr.working-calendars.view')) {
            $item('Company default working calendar', WorkingCalendar::query()->where('is_default', true)->where('is_active', true)->exists()
                || CalendarAssignment::query()->exists(), 'hr.working-calendars.index');
        }
        if ($user->can('hr.holiday-lists.view')) {
            $year = today()->addMonth()->year;
            $item("Holidays entered for {$year}", HolidayList::query()->where('is_active', true)
                ->whereHas('holidays', fn ($q) => $q->whereIn('type', ['public', 'company'])->whereYear('date', $year))->exists(), 'hr.holiday-lists.index', 'None entered');
        }

        return $items ? [['type' => 'list', 'title' => 'Setup readiness', 'items' => $items]] : [];
    }

    /** @return array<string, int> category value => active employees */
    private function activeByCategory(User $user): array
    {
        $counts = Employee::query()->visibleTo($user)->where('status', EmploymentStatus::Active->value)
            ->select('employment_category', DB::raw('count(*) as n'))->groupBy('employment_category')->toBase()->pluck('n', 'employment_category');

        return collect(EmploymentCategory::cases())->mapWithKeys(fn (EmploymentCategory $c) => [$c->value => (int) ($counts[$c->value] ?? 0)])->all();
    }

    /** Temporary employees due within the reminder period (today inclusive). */
    public function approaching(Builder $query): Builder
    {
        return $query->where('employment_category', EmploymentCategory::Temporary->value)
            ->whereBetween('expected_confirmation_date', [today(), today()->addDays($this->settings->reminderDays())]);
    }

    public function overdue(Builder $query): Builder
    {
        return $query->where('employment_category', EmploymentCategory::Temporary->value)->where('expected_confirmation_date', '<', today());
    }

    /** Active employees per visible business division (Knit, Garment, Shared Operations, ...). @return list<array{name: string, count: int}> */
    public function byDivision(User $user): array
    {
        if (! $user->can('hr.employees.view')) {
            return [];
        }
        $counts = Employee::query()->visibleTo($user)->where('status', EmploymentStatus::Active->value)
            ->select('division_id', DB::raw('count(*) as n'))->groupBy('division_id')->pluck('n', 'division_id');

        return BusinessDivision::query()->whereIn('id', $counts->keys())->orderBy('name')->get()
            ->map(fn ($d) => ['name' => $d->name, 'count' => (int) $counts[$d->id]])->all();
    }

    /**
     * Active employees by department (rows) and employment type (columns).
     *
     * @return array{types: array<int, string>, rows: list<array{department: string, counts: array<int, int>, total: int}>}
     */
    public function departmentBreakdown(User $user): array
    {
        if (! $user->can('hr.employees.view')) {
            return ['types' => [], 'rows' => []];
        }
        $data = Employee::query()->visibleTo($user)->where('status', EmploymentStatus::Active->value)
            ->join('departments', 'departments.id', '=', 'hr_employees.department_id')
            ->join('hr_employment_types', 'hr_employment_types.id', '=', 'hr_employees.employment_type_id')
            ->select('departments.name as department', 'hr_employment_types.id as type_id', 'hr_employment_types.name as type_name', DB::raw('count(*) as n'))
            ->groupBy('departments.name', 'hr_employment_types.id', 'hr_employment_types.name')->orderBy('departments.name')->get();

        $types = $data->pluck('type_name', 'type_id')->sort()->all();
        $rows = [];
        foreach ($data->groupBy('department') as $department => $items) {
            $counts = $items->pluck('n', 'type_id')->map(fn ($n) => (int) $n)->all();
            $rows[] = ['department' => (string) $department, 'counts' => $counts, 'total' => array_sum($counts)];
        }

        return ['types' => $types, 'rows' => $rows];
    }
}
