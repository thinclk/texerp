<?php

namespace App\Modules\Leave\Services;

use App\Models\User;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use Illuminate\Database\Eloquent\Builder;

/** Workspace figures. Only for people who may view requests, and only their scope. */
class LeaveDashboard
{
    private const UPCOMING_DAYS = 30;

    private const LIST = 10;

    /** For the HR overview. @return list<array<string, mixed>> */
    public function onLeaveToday(User $user): array
    {
        if (! $user->can('leave.requests.view')) {
            return [];
        }

        return [['label' => 'On leave today', 'route' => 'leave.requests.index', 'hint' => 'Approved leave, half days included',
            'value' => $this->approved($user)->whereHas('leaveDays', fn ($q) => $q->whereDate('date', today()))->distinct()->count('employee_id')]];
    }

    /** @return list<array<string, mixed>> */
    public function stats(User $user): array
    {
        if (! $user->can('leave.requests.view')) {
            return [];
        }
        $route = 'leave.requests.index';

        return [
            ['label' => 'Employees on leave today', 'route' => $route] + $this->onLeaveToday($user)[0],
            ['label' => 'Pending leave requests', 'route' => $route, 'value' => $this->pending($user)->count()],
            ['label' => 'Upcoming approved leave', 'route' => $route, 'value' => $this->upcoming($user)->count(), 'hint' => 'Starting in the next '.self::UPCOMING_DAYS.' days'],
            ['label' => 'Approved this month', 'route' => $route, 'hint' => 'Requests approved since '.today()->startOfMonth()->format('j M'),
                'value' => $this->approved($user)->where('reviewed_at', '>=', today()->startOfMonth())->count()],
        ];
    }

    /** The upcoming leave and the approvals waiting. @return list<array<string, mixed>> */
    public function charts(User $user): array
    {
        if (! $user->can('leave.requests.view')) {
            return [];
        }
        $rows = fn (Builder $query) => $query->with(['employee:id,display_name', 'type:id,name'])->orderBy('from_date')->limit(self::LIST)->get()
            ->map(fn (LeaveRequest $r) => [$r->employee->display_name, $r->type->name, $r->period(), $r->days])->all();
        $columns = ['Employee', 'Leave type', 'Dates', 'Days'];

        return [
            ['type' => 'table', 'title' => 'Upcoming approved leave', 'columns' => $columns, 'rows' => $rows($this->upcoming($user)), 'empty' => 'No approved leave coming up.'],
            ['type' => 'table', 'title' => 'Pending leave approvals', 'columns' => $columns, 'rows' => $rows($this->pending($user)), 'empty' => 'Nothing is waiting for approval.'],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function readiness(User $user): array
    {
        if (! $user->can('leave.settings.view')) {
            return [];
        }
        $active = LeaveType::query()->where('is_active', true)->get();
        $unconfirmed = $active->whereNull('pay_type')->count();

        return [['type' => 'list', 'title' => 'Setup readiness', 'items' => [
            ['label' => 'Leave types', 'route' => 'leave.configuration', 'tone' => $active->isEmpty() || $unconfirmed ? 'warning' : 'success',
                'value' => $active->isEmpty() ? 'None active' : ($unconfirmed ? "{$unconfirmed} without confirmed pay treatment" : 'Ready')],
        ]]];
    }

    private function approved(User $user): Builder
    {
        return LeaveRequest::query()->visibleTo($user)->where('status', 'approved');
    }

    private function pending(User $user): Builder
    {
        return LeaveRequest::query()->visibleTo($user)->where('status', 'submitted');
    }

    private function upcoming(User $user): Builder
    {
        return $this->approved($user)->whereDate('from_date', '>', today())->whereDate('from_date', '<=', today()->addDays(self::UPCOMING_DAYS));
    }
}
