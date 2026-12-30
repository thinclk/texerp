<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Payroll\Models\Slip;
use App\Modules\Payroll\Models\SlipLine;
use App\Modules\Payroll\Support\Money;

/** Payroll figures and reports, from finalised slips within the viewer's scope. */
class PayrollQueries
{
    private function slips(User $user, array $f)
    {
        return Slip::query()->visibleTo($user)->where('status', 'finalised')
            ->whereDate('period_end', '>=', $f['from'])->whereDate('period_end', '<=', $f['to'])
            ->when($f['division_id'] ?? null, fn ($q, $id) => $q->where('division_id', $id))
            ->when($f['department_id'] ?? null, fn ($q, $id) => $q->where('department_id', $id))
            ->when($f['employee_id'] ?? null, fn ($q, $id) => $q->where('employee_id', $id))
            ->when(($f['search'] ?? '') !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->search($f['search'])->select('hr_employees.id')));
    }

    private function sum($items, string $column): string
    {
        return Money::round(Money::add(...$items->map(fn ($s) => Money::of($s->getRawOriginal($column)))->values()->all()));
    }

    public function register(User $user, array $f): array
    {
        $slips = $this->slips($user, $f)->with('employee:id,display_name,employee_code')->orderBy('period_end')->orderBy('employee_id')->get();
        $columns = ['basic', 'overtime', 'gross', 'deductions', 'net', 'employer'];
        $rows = $slips->map(fn (Slip $s) => [$s->period_end->format('Y-m-d'), $s->employee->employee_code, $s->employee->display_name,
            ...array_map(fn ($c) => $s->getRawOriginal($c), $columns), $s->paid_at ? 'Paid' : 'Unpaid'])->all();

        return ['headers' => ['Period end', 'Code', 'Name', 'Basic', 'Overtime', 'Gross', 'Deductions', 'Net', 'Employer contributions', 'Payment'], 'rows' => $rows,
            'totals' => ['Slips' => $slips->count(), 'Gross' => $this->sum($slips, 'gross'), 'Net' => $this->sum($slips, 'net')]];
    }

    /** Employer cost as allocated to divisions; the parts add up to the total cost. */
    public function byDivision(User $user, array $f): array
    {
        $slips = $this->slips($user, $f)->with(['allocations', 'division:id,name'])->get();
        $names = BusinessDivision::query()->pluck('name', 'id');
        $rows = $slips->flatMap->allocations->groupBy('division_id')->map(fn ($parts, $division) => [$names[$division] ?? '—', $parts->pluck('slip_id')->unique()->count(), $this->sum($parts, 'amount')])->sortBy(0)->values()->all();

        return ['headers' => ['Division', 'Slips', 'Employer cost'], 'rows' => $rows, 'totals' => ['Employer cost' => $this->sum($slips, 'cost'), 'Net pay' => $this->sum($slips, 'net')]];
    }

    private function lines(User $user, array $f, array $categories)
    {
        return SlipLine::query()->whereIn('slip_id', $this->slips($user, $f)->select('hr_payroll_slips.id'))->whereIn('category', $categories)->get();
    }

    public function deductions(User $user, array $f): array
    {
        $lines = $this->lines($user, $f, ['deduction']);
        $rows = $lines->groupBy('code')->map(fn ($g, $code) => [$code, $g->first()->name, $g->count(), $this->sum($g, 'amount')])->sortKeys()->values()->all();

        return ['headers' => ['Code', 'Deduction', 'Slips', 'Amount'], 'rows' => $rows, 'totals' => ['Total' => $this->sum($lines, 'amount')]];
    }

    public function contributions(User $user, array $f): array
    {
        $lines = $this->lines($user, $f, ['deduction', 'employer'])->filter(fn ($l) => preg_match('/_(EE|ER)$/', $l->code));
        $rows = $lines->groupBy(fn ($l) => substr($l->code, 0, -3))->map(fn ($g, $code) => [$code,
            $this->sum($g->where('category', 'deduction'), 'amount'), $this->sum($g->where('category', 'employer'), 'amount'), $this->sum($g, 'amount')])->sortKeys()->values()->all();

        return ['headers' => ['Contribution', 'Employee', 'Employer', 'Total'], 'rows' => $rows];
    }
}
