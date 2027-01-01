<?php

namespace App\Modules\Overtime\Services;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Support\ShiftMath;
use App\Modules\Overtime\Models\OvertimeClaim;
use App\Modules\Overtime\Models\OvertimeRule;

/** Workspace figures and the two overtime reports, all scope-limited. */
class OvertimeQueries
{
    private function filtered(User $user, array $f)
    {
        return OvertimeClaim::query()->visibleTo($user)->whereDate('date', '>=', $f['from'])->whereDate('date', '<=', $f['to'])
            ->when($f['division_id'] ?? null, fn ($q, $id) => $q->where('division_id', $id))
            ->when($f['department_id'] ?? null, fn ($q, $id) => $q->where('department_id', $id))
            ->when($f['employee_id'] ?? null, fn ($q, $id) => $q->where('employee_id', $id))
            ->when(($f['search'] ?? '') !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->search($f['search'])->select('hr_employees.id')))
            ->with('employee:id,display_name,employee_code');
    }

    /** Per employee: approved time by category, and what is still waiting. */
    public function monthly(User $user, array $f): array
    {
        $rows = $this->filtered($user, $f)->get()->groupBy('employee_id')->map(function ($claims) {
            $e = $claims->first()->employee;
            $approved = $claims->where('status', 'approved');

            return [$e->employee_code, $e->display_name,
                ...array_map(fn ($c) => ShiftMath::hours((int) $approved->where('category', $c)->sum('approved_minutes')), array_keys(OvertimeRule::CATEGORIES)),
                ShiftMath::hours((int) $approved->sum('approved_minutes')),
                ShiftMath::hours((int) $claims->whereIn('status', ['detected', 'reviewed', 'submitted'])->sum('requested_minutes'))];
        })->sortBy(1)->values()->all();

        return ['headers' => ['Code', 'Name', ...array_values(OvertimeRule::CATEGORIES), 'Approved total', 'Not yet approved'], 'rows' => $rows];
    }

    public function approved(User $user, array $f): array
    {
        $claims = $this->filtered($user, $f)->where('status', 'approved')->orderBy('date')->orderBy('employee_id')->get();
        $rows = $claims->map(fn (OvertimeClaim $c) => [$c->date->format('Y-m-d'), $c->employee->employee_code, $c->employee->display_name, OvertimeRule::CATEGORIES[$c->category],
            $c->detected_minutes, $c->requested_minutes, $c->approved_minutes, $c->needs_review ? 'Attendance changed' : ''])->all();

        return ['headers' => ['Date', 'Code', 'Name', 'Category', 'Detected (min)', 'Requested (min)', 'Approved (min)', 'Note'], 'rows' => $rows,
            'totals' => ['Approved hours' => ShiftMath::hours((int) $claims->sum('approved_minutes'))]];
    }

    /** For the Leave & Overtime workspace. @return list<array<string, mixed>> */
    public function approvals(User $user): array
    {
        if (! $user->can('overtime.claims.view')) {
            return [];
        }
        $rows = OvertimeClaim::query()->visibleTo($user)->where('status', 'submitted')->with('employee:id,display_name')->orderBy('date')->limit(10)->get()
            ->map(fn (OvertimeClaim $c) => [$c->employee->display_name, $c->date->format('j M Y'), OvertimeRule::CATEGORIES[$c->category], ShiftMath::hours((int) $c->requested_minutes)])->all();

        return [['type' => 'table', 'title' => 'Pending overtime approvals', 'columns' => ['Employee', 'Date', 'Category', 'Requested'], 'rows' => $rows,
            'empty' => 'Nothing is waiting for approval.']];
    }

    /** @return list<array<string, mixed>> */
    public function readiness(User $user): array
    {
        if (! $user->can('overtime.rules.view')) {
            return [];
        }
        $active = OvertimeRule::query()->where('is_active', true)->get();
        $unrated = $active->whereNull('multiplier')->count();

        return [['type' => 'list', 'title' => 'Setup readiness', 'items' => [
            ['label' => 'Overtime rules', 'route' => 'overtime.overtime-rules.index', 'tone' => $active->isEmpty() || $unrated ? 'warning' : 'success',
                'value' => $active->isEmpty() ? 'None active' : ($unrated ? "{$unrated} without a rate multiplier" : 'Ready')],
        ]]];
    }
}
