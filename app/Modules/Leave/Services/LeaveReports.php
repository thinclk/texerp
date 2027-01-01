<?php

namespace App\Modules\Leave\Services;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveTransaction;
use App\Modules\Leave\Models\LeaveType;

/** Leave Balance and Leave History, limited to the viewer's scope. */
class LeaveReports
{
    public function __construct(private readonly LeaveSettings $settings) {}

    private function employees(User $user, array $f)
    {
        return Employee::query()->visibleTo($user)
            ->when($f['division_id'] ?? null, fn ($q, $id) => $q->where('hr_employees.division_id', $id))
            ->when($f['department_id'] ?? null, fn ($q, $id) => $q->where('hr_employees.department_id', $id))
            ->when($f['employee_id'] ?? null, fn ($q, $id) => $q->where('hr_employees.id', $id))
            ->when(($f['search'] ?? '') !== '', fn ($q) => $q->search($f['search']));
    }

    /** Balances of the leave year that contains the end date. */
    public function balances(User $user, array $f): array
    {
        $year = $this->settings->yearOf($f['to']);
        $employees = $this->employees($user, $f)->orderBy('display_name')->get(['hr_employees.id', 'display_name', 'employee_code'])->keyBy('id');
        $types = LeaveType::query()->pluck('name', 'id');
        $sums = LeaveTransaction::query()->where('leave_year', $year)->whereIn('employee_id', $employees->keys())
            ->selectRaw("employee_id, leave_type_id, sum(case when entry_type in ('consumption','restoration') then 0 else days end) as granted, sum(case when entry_type in ('consumption','restoration') then -days else 0 end) as taken, sum(days) as balance")
            ->groupBy('employee_id', 'leave_type_id')->get()->groupBy('employee_id');
        $rows = [];
        foreach ($employees as $id => $e) {
            foreach ($sums->get($id, []) as $s) {
                $rows[] = [$e->employee_code, $e->display_name, $types[$s->leave_type_id] ?? '', $year, (float) $s->granted, (float) $s->taken, (float) $s->balance];
            }
        }

        return ['headers' => ['Code', 'Name', 'Leave type', 'Leave year', 'Granted', 'Taken', 'Balance'], 'rows' => $rows];
    }

    public function history(User $user, array $f): array
    {
        $rows = LeaveRequest::query()->whereIn('employee_id', $this->employees($user, $f)->select('hr_employees.id'))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->whereDate('from_date', '<=', $f['to'])->whereDate('to_date', '>=', $f['from'])
            ->with(['employee:id,display_name,employee_code', 'type:id,name', 'reviewer:id,name'])->orderBy('from_date')->orderBy('id')->get()
            ->map(fn (LeaveRequest $r) => [$r->employee->employee_code, $r->employee->display_name, $r->type->name, $r->from_date->format('Y-m-d'), $r->to_date->format('Y-m-d'),
                $r->days, LeaveRequest::STATUSES[$r->status], $r->reviewer?->name ?? ''])->all();

        return ['headers' => ['Code', 'Name', 'Leave type', 'From', 'To', 'Days', 'Status', 'Decided by'], 'rows' => $rows, 'totals' => ['Requests' => count($rows), 'Days' => array_sum(array_column($rows, 5))]];
    }
}
