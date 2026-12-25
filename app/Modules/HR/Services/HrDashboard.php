<?php

namespace App\Modules\HR\Services;

use App\Models\User;
use App\Modules\HR\Enums\EmploymentCategory;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\Holiday;
use App\Modules\HR\Models\RosterEntry;
use App\Modules\HR\Models\ShiftAssignment;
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

    /** Every HR figure the user may see. @return list<array{label: string, value: int, route?: ?string}> */
    public function stats(User $user): array
    {
        if (! $user->can('hr.employees.view')) {
            return [];
        }
        $stats = [...$this->lifecycle($user), ...$this->scheduling($user)];
        foreach ($this->byDivision($user) as $row) {
            $stats[] = ['label' => $row['name'].' employees', 'value' => $row['count'], 'route' => 'hr.employees.index'];
        }

        return $stats;
    }

    /** The few headline figures of the HR overview. @return list<array{label: string, value: int, route?: ?string}> */
    public function overview(User $user): array
    {
        if (! $user->can('hr.employees.view')) {
            return [];
        }
        $base = fn (): Builder => Employee::query()->visibleTo($user);
        $active = fn (): Builder => $base()->where('status', EmploymentStatus::Active->value);
        $stats = [
            ['label' => 'Total employees', 'value' => $base()->count(), 'route' => 'hr.employees.index'],
            ['label' => 'Active employees', 'value' => $active()->count(), 'route' => 'hr.employees.index'],
        ];
        if ($user->can('hr.confirmations.view')) {
            $stats[] = ['label' => 'Pending confirmations', 'value' => $this->approaching($active())->count() + $this->overdue($active())->count(), 'route' => 'hr.confirmations.index'];
        }

        return $stats;
    }

    /** People figures of the Employee Lifecycle workspace. @return list<array{label: string, value: int, route?: ?string}> */
    public function lifecycle(User $user): array
    {
        if (! $user->can('hr.employees.view')) {
            return [];
        }
        $base = fn (): Builder => Employee::query()->visibleTo($user);
        $active = fn (): Builder => $base()->where('status', EmploymentStatus::Active->value);
        $stats = [
            ['label' => 'Total employees', 'value' => $base()->count(), 'route' => 'hr.employees.index'],
            ['label' => 'Active employees', 'value' => $active()->count(), 'route' => 'hr.employees.index'],
            ['label' => 'Temporary employees', 'value' => $active()->where('employment_category', EmploymentCategory::Temporary->value)->count(), 'route' => 'hr.employees.index'],
            ['label' => 'Permanent employees', 'value' => $active()->where('employment_category', EmploymentCategory::Permanent->value)->count(), 'route' => 'hr.employees.index'],
        ];
        if ($user->can('hr.epf.view')) {
            $stats[] = ['label' => 'EPF-registered employees', 'value' => $active()->whereHas('epf', fn ($q) => $q->where('status', 'registered'))->count(), 'route' => 'hr.employees.index'];
            $stats[] = ['label' => 'Non-registered employees', 'value' => $active()->whereHas('epf', fn ($q) => $q->where('status', 'not_registered'))->count(), 'route' => 'hr.employees.index'];
            $stats[] = ['label' => 'EPF status not recorded', 'value' => $active()->whereDoesntHave('epf')->count(), 'route' => 'hr.employees.index'];
        }
        $stats[] = ['label' => 'New joiners this month', 'value' => $base()->whereBetween('date_of_joining', [today()->startOfMonth(), today()->endOfMonth()])->count(), 'route' => 'hr.employees.index'];
        if ($user->can('hr.confirmations.view')) {
            $stats[] = ['label' => 'Approaching confirmation', 'value' => $this->approaching($active())->count(), 'route' => 'hr.confirmations.index'];
            $stats[] = ['label' => 'Overdue for confirmation', 'value' => $this->overdue($active())->count(), 'route' => 'hr.confirmations.index'];
        }

        return $stats;
    }

    /** @return list<array<string, mixed>> headcount by division and by employment category */
    public function headcountCharts(User $user): array
    {
        if (! $user->can('hr.employees.view')) {
            return [];
        }
        $categories = Employee::query()->visibleTo($user)->where('status', EmploymentStatus::Active->value)
            ->select('employment_category', DB::raw('count(*) as n'))->groupBy('employment_category')->toBase()->pluck('n', 'employment_category');

        return [
            ['type' => 'bars', 'title' => 'Active employees by division', 'items' => array_map(
                fn (array $row) => ['label' => $row['name'], 'value' => $row['count']], $this->byDivision($user))],
            ['type' => 'bars', 'title' => 'Active employees by employment category', 'items' => $categories->isEmpty() ? [] : array_map(
                fn (EmploymentCategory $c) => ['label' => $c->label(), 'value' => (int) ($categories[$c->value] ?? 0)], EmploymentCategory::cases())],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function lifecycleCharts(User $user): array
    {
        if (! $user->can('hr.employees.view')) {
            return [];
        }
        $breakdown = $this->departmentBreakdown($user);

        return [
            ...$this->headcountCharts($user),
            ['type' => 'table', 'title' => 'Active employees by department and employment type',
                'columns' => ['Department', ...array_values($breakdown['types']), 'Total'],
                'rows' => array_map(fn (array $r) => [$r['department'], ...array_map(fn ($id) => $r['counts'][$id] ?? 0, array_keys($breakdown['types'])), $r['total']], $breakdown['rows'])],
            $this->monthlyChart($user, 'New joiners, last 6 months', 'Joiners', 'date_of_joining'),
            $this->monthlyChart($user, 'Departures, last 6 months', 'Departures', 'last_working_date'),
        ];
    }

    /**
     * Employees per month of a date column. A future date (a notice period still running) is not counted.
     * Departures rely on the last working date that is recorded when someone is marked as having left.
     *
     * @return array<string, mixed>
     */
    private function monthlyChart(User $user, string $title, string $series, string $column): array
    {
        $points = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = today()->startOfMonth()->subMonths($i);
            $end = $month->copy()->endOfMonth()->min(today());
            $count = Employee::query()->visibleTo($user)->whereDate($column, '>=', $month)->whereDate($column, '<=', $end)->count();
            $points[] = ['label' => $month->format('M'), 'values' => [$count]];
        }

        return ['type' => 'columns', 'title' => $title, 'series' => [['name' => $series, 'tone' => 'brand']], 'points' => $points, 'empty' => 'None recorded in this period.'];
    }

    /**
     * What is PLANNED, never who attended.
     *
     * @return list<array{label: string, value: int, route: string}>
     */
    public function scheduling(User $user): array
    {
        $stats = [];
        $active = fn (): Builder => Employee::query()->visibleTo($user)->where('status', EmploymentStatus::Active->value);
        $visibleIds = fn () => Employee::query()->visibleTo($user)->select('hr_employees.id');
        if ($user->can('hr.shift-assignments.view')) {
            $today = today()->toDateString();
            $assigned = $active()->whereIn('hr_employees.id', ShiftAssignment::query()->overlapping($today, $today)->select('employee_id'))->count();
            $stats[] = ['label' => 'With a shift assigned', 'value' => $assigned, 'route' => 'hr.shift-assignments.index'];
            $stats[] = ['label' => 'Without a shift', 'value' => $active()->count() - $assigned, 'route' => 'hr.shift-assignments.index'];
        }
        if ($user->can('hr.roster.view')) {
            $today = today()->toDateString();
            $schedules = app(ScheduleResolver::class)->resolveRange($active()->get(), $today, $today);
            $stats[] = ['label' => 'Scheduled to work today', 'value' => collect($schedules)->filter(fn ($d) => $d[$today]->isScheduled())->count(), 'route' => 'hr.roster.index'];
            $upcoming = fn () => RosterEntry::query()->active()->whereIn('employee_id', $visibleIds())->whereDate('date', '>=', today());
            $stats[] = ['label' => 'Upcoming shift overrides', 'value' => $upcoming()->where('is_holiday_work', false)->count(), 'route' => 'hr.roster.index'];
            $stats[] = ['label' => 'Upcoming holiday work', 'value' => $upcoming()->where('is_holiday_work', true)->count(), 'route' => 'hr.roster.index'];
        }
        if ($user->can('hr.holiday-lists.view')) {
            $stats[] = ['label' => 'Holidays in the next 30 days', 'value' => Holiday::query()->whereIn('type', ['public', 'company'])
                ->whereBetween('date', [today(), today()->addDays(30)])->whereHas('list', fn ($q) => $q->where('is_active', true))->distinct()->count('date'), 'route' => 'hr.holiday-lists.index'];
        }

        return $stats;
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
