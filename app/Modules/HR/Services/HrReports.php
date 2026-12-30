<?php

namespace App\Modules\HR\Services;

use App\Models\User;
use App\Modules\HR\Enums\EmploymentCategory;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\ShiftAssignment;
use App\Modules\HR\Support\ShiftMath;
use Illuminate\Database\Eloquent\Builder;

/** Queries of the basic HR reports. Every one starts from the employees the viewer may see; no personal or pay data. */
class HrReports
{
    public function __construct(private readonly ScheduleResolver $schedules) {}

    private function employees(User $user, array $f): Builder
    {
        return Employee::query()->visibleTo($user)
            ->when($f['division_id'] ?? null, fn ($q, $id) => $q->where('hr_employees.division_id', $id))
            ->when($f['department_id'] ?? null, fn ($q, $id) => $q->where('hr_employees.department_id', $id))
            ->when($f['employee_id'] ?? null, fn ($q, $id) => $q->where('hr_employees.id', $id))
            ->when(($f['search'] ?? '') !== '', fn ($q) => $q->search($f['search']));
    }

    public function register(User $user, array $f): array
    {
        $rows = $this->employees($user, $f)->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->with(['division:id,name', 'department:id,name', 'designation:id,name', 'employmentType:id,name'])->orderBy('display_name')->get()
            ->map(fn (Employee $e) => [$e->employee_code, $e->display_name, $e->division?->name ?? '', $e->department?->name ?? '', $e->designation?->name ?? '',
                $e->employmentType?->name ?? '', $e->employment_category->label(), $e->status->label(), $e->date_of_joining?->format('Y-m-d') ?? ''])->all();

        return ['headers' => ['Code', 'Name', 'Division', 'Department', 'Designation', 'Employment type', 'Category', 'Status', 'Joined'], 'rows' => $rows, 'totals' => ['Employees' => count($rows)]];
    }

    public function headcount(User $user, array $f): array
    {
        $rows = $this->employees($user, $f)->where('status', EmploymentStatus::Active->value)->with(['division:id,name', 'department:id,name'])->get()
            ->groupBy(fn (Employee $e) => ($e->division?->name ?? '—').'|'.($e->department?->name ?? '—'))->sortKeys()
            ->map(function ($group, string $key) {
                [$division, $department] = explode('|', $key);
                $permanent = $group->filter->isPermanent()->count();

                return [$division, $department, $group->count() - $permanent, $permanent, $group->count()];
            })->values()->all();

        return ['headers' => ['Division', 'Department', 'Temporary', 'Permanent', 'Total'], 'rows' => $rows, 'totals' => ['Active employees' => array_sum(array_column($rows, 4))]];
    }

    /** Temporary employees whose expected confirmation date is on or before the end date, overdue ones included. */
    public function confirmationsDue(User $user, array $f): array
    {
        $rows = $this->employees($user, $f)->where('status', EmploymentStatus::Active->value)->where('employment_category', EmploymentCategory::Temporary->value)
            ->whereNotNull('expected_confirmation_date')->whereDate('expected_confirmation_date', '<=', $f['to'])
            ->with(['department:id,name'])->orderBy('expected_confirmation_date')->get()
            ->map(fn (Employee $e) => [$e->employee_code, $e->display_name, $e->department?->name ?? '', $e->date_of_joining->format('Y-m-d'),
                $e->expected_confirmation_date->format('Y-m-d'), $e->expected_confirmation_date->lt(today()) ? 'Overdue' : 'Upcoming'])->all();

        return ['headers' => ['Code', 'Name', 'Department', 'Joined', 'Expected confirmation', 'State'], 'rows' => $rows, 'totals' => ['Due' => count($rows)]];
    }

    public function shiftAssignments(User $user, array $f): array
    {
        $employees = $this->employees($user, $f)->select('hr_employees.id');
        $rows = ShiftAssignment::query()->overlapping($f['from'], $f['to'])->whereIn('employee_id', $employees)->with(['employee:id,display_name,employee_code', 'shiftType:id,name'])
            ->get()->sortBy(fn ($a) => $a->employee->display_name)->values()
            ->map(fn (ShiftAssignment $a) => [$a->employee->employee_code, $a->employee->display_name, $a->shiftType->name,
                $a->effective_from->format('Y-m-d'), $a->effective_to?->format('Y-m-d') ?? 'Open'])->all();

        return ['headers' => ['Code', 'Name', 'Shift', 'From', 'To'], 'rows' => $rows, 'totals' => ['Assignments' => count($rows)]];
    }

    public function roster(User $user, array $f): array
    {
        $employees = $this->employees($user, $f)->orderBy('display_name')->limit(1000)->get();
        $rows = [];
        foreach ($employees->chunk(100) as $chunk) {
            $days = $this->schedules->resolveRange($chunk, $f['from'], $f['to']);
            foreach ($chunk as $e) {
                foreach ($days[$e->id] as $date => $s) {
                    if ($s->status === 'not_employed') {
                        continue;
                    }
                    $rows[] = [$date, $e->employee_code, $e->display_name, $s->shiftName ?? '', $s->statusLabel(),
                        $s->startsAt?->format('H:i') ?? '', $s->endsAt?->format('H:i') ?? '', $s->isScheduled() ? ShiftMath::hours($s->grossMinutes) : ''];
                }
            }
        }
        usort($rows, fn ($a, $b) => [$a[0], $a[2]] <=> [$b[0], $b[2]]);

        return ['headers' => ['Date', 'Code', 'Name', 'Shift', 'Status', 'Start', 'End', 'Gross'], 'rows' => $rows];
    }
}
