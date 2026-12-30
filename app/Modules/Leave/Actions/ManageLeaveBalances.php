<?php

namespace App\Modules\Leave\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\Leave\Models\LeaveTransaction;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Services\LeaveBalances;
use App\Modules\Leave\Services\LeaveSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Opening balances, manual allocations and adjustments, yearly or monthly entitlement, carry-forward and expiry. */
class ManageLeaveBalances
{
    public function __construct(
        private readonly EmployeeAccess $access,
        private readonly LeaveBalances $balances,
        private readonly LeaveSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    /** @param  array<string, mixed>  $input */
    public function record(User $actor, array $input): LeaveTransaction
    {
        $v = Validator::make($input, [
            'employee_id' => ['required', 'integer'],
            'leave_type_id' => ['required', 'integer', Rule::exists('hr_leave_types', 'id')],
            'leave_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'entry_type' => ['required', Rule::in(['opening', 'allocation', 'adjustment'])],
            'days' => ['required', 'numeric', 'between:-366,366', 'decimal:0,2', 'not_in:0'],
            'note' => ['required_if:entry_type,adjustment', 'nullable', 'string', 'max:255'],
        ])->validate();
        $employee = Employee::query()->findOrFail($v['employee_id']);
        $this->access->ensure($actor, 'leave.balances.manage', $employee);
        if ($v['entry_type'] !== 'adjustment' && $v['days'] < 0) {
            throw ValidationException::withMessages(['days' => 'Use an adjustment to reduce a balance.']);
        }

        return DB::transaction(function () use ($actor, $v, $employee) {
            Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $key = $v['entry_type'] === 'opening' ? "opening|{$employee->id}|{$v['leave_type_id']}|{$v['leave_year']}" : null;
            if ($key && LeaveTransaction::query()->where('dedupe_key', $key)->exists()) {
                throw ValidationException::withMessages(['entry_type' => 'The opening balance is already recorded; use an adjustment.']);
            }
            [$start] = $this->settings->bounds((int) $v['leave_year']);
            $entry = LeaveTransaction::query()->create($v + ['effective_date' => $start, 'dedupe_key' => $key, 'created_by' => $actor->id]);
            $this->audit->record('leave.balance.'.$v['entry_type'], $entry, null, ['days' => $v['days'], 'year' => $v['leave_year'], 'note' => $v['note'] ?? null], $actor, $employee->label());

            return $entry;
        });
    }

    /**
     * Grants the type's entitlement for a leave year to eligible active employees in the actor's scope. Running it
     * again adds nothing already granted. Monthly accrual grants one twelfth per month begun.
     */
    public function grant(User $actor, int $leaveTypeId, int $year): int
    {
        $this->access->ensure($actor, 'leave.balances.manage');
        $type = LeaveType::query()->where('is_active', true)->findOrFail($leaveTypeId);
        [$from, $to] = $this->settings->bounds($year);
        $policy = $type->policyOn($from->toDateString());
        if (($policy['annual_entitlement'] ?? null) === null) {
            throw ValidationException::withMessages(['leave_type_id' => 'No annual entitlement is configured for this leave type.']);
        }
        $monthly = $policy['accrual_method'] === 'monthly';
        $until = CarbonImmutable::today()->min($to);
        $months = 0;
        for ($m = $from; $m <= $until && $months < 12; $m = $m->addMonth()) {
            $months++;
        }
        $added = 0;
        $employees = Employee::query()->visibleTo($actor)->where('status', EmploymentStatus::Active->value)
            ->when($policy['employment_category'] ?? null, fn ($q, $c) => $q->where('employment_category', $c))
            ->when($policy['employment_type_id'] ?? null, fn ($q, $t) => $q->where('employment_type_id', $t))->get();

        DB::transaction(function () use ($actor, $type, $year, $from, $policy, $monthly, $months, $employees, &$added) {
            foreach ($employees as $employee) {
                $eligibleFrom = $employee->date_of_joining->copy()->addMonths((int) ($policy['min_service_months'] ?? 0));
                $periods = $monthly ? range(1, max(1, $months)) : [0];
                foreach ($months === 0 && $monthly ? [] : $periods as $month) {
                    $start = $monthly ? $from->addMonths($month - 1) : $from;
                    if ($eligibleFrom->gt($monthly ? $start->endOfMonth() : $from->addYear()->subDay())) {
                        continue;
                    }
                    $total = (float) $policy['annual_entitlement'];
                    // The last month takes the rounding difference so twelve months add up to the entitlement.
                    $days = ! $monthly ? $total : ($month === 12 ? round($total - 11 * round($total / 12, 2), 2) : round($total / 12, 2));
                    $key = "allocation|{$employee->id}|{$type->id}|{$year}|{$month}";
                    if ($days <= 0 || LeaveTransaction::query()->where('dedupe_key', $key)->exists()) {
                        continue;
                    }
                    LeaveTransaction::query()->create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'leave_year' => $year, 'entry_type' => 'allocation',
                        'days' => $days, 'effective_date' => $start, 'note' => $monthly ? 'Monthly accrual' : 'Annual entitlement', 'dedupe_key' => $key, 'created_by' => $actor->id]);
                    $added++;
                }
            }
        });
        $this->audit->record('leave.balance.granted', $type, null, ['year' => $year, 'entries' => $added], $actor, $type->name);

        return $added;
    }

    /** Ends a leave year: moves at most the permitted days into the next year and expires the rest. Once per employee. */
    public function closeYear(User $actor, int $leaveTypeId, int $year): int
    {
        $this->access->ensure($actor, 'leave.balances.manage');
        $type = LeaveType::query()->findOrFail($leaveTypeId);
        [$from, $to] = $this->settings->bounds($year);
        if ($to->gte(today())) {
            throw ValidationException::withMessages(['leave_year' => 'The leave year has not ended yet.']);
        }
        $max = (float) ($type->policyOn($to->toDateString())['carry_forward_max'] ?? 0);
        $closed = 0;
        foreach (Employee::query()->visibleTo($actor)->get() as $employee) {
            DB::transaction(function () use ($actor, $type, $year, $to, $max, $employee, &$closed) {
                Employee::query()->lockForUpdate()->findOrFail($employee->id);
                $key = "close|{$employee->id}|{$type->id}|{$year}";
                $balance = $this->balances->balance($employee->id, $type->id, $year);
                if ($balance <= 0 || LeaveTransaction::query()->where('dedupe_key', "{$key}|expiry")->exists()) {
                    return;
                }
                $carry = min($balance, $max);
                $base = ['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'created_by' => $actor->id];
                LeaveTransaction::query()->create($base + ['leave_year' => $year, 'entry_type' => 'expiry', 'days' => -$balance, 'effective_date' => $to,
                    'note' => "Year closed; {$carry} carried forward", 'dedupe_key' => "{$key}|expiry"]);
                if ($carry > 0) {
                    LeaveTransaction::query()->create($base + ['leave_year' => $year + 1, 'entry_type' => 'carry_forward', 'days' => $carry, 'effective_date' => $to->addDay(), 'dedupe_key' => "{$key}|carry"]);
                }
                $closed++;
            });
        }
        $this->audit->record('leave.balance.year_closed', $type, null, ['year' => $year, 'employees' => $closed], $actor, $type->name);

        return $closed;
    }

    /** Removes carried-forward days that were not used before their expiry date. */
    public function expireCarried(User $actor, int $leaveTypeId, int $year): int
    {
        $this->access->ensure($actor, 'leave.balances.manage');
        $type = LeaveType::query()->findOrFail($leaveTypeId);
        [$from] = $this->settings->bounds($year);
        $months = $type->policyOn($from->toDateString())['carry_forward_expiry_months'] ?? null;
        if (! $months) {
            throw ValidationException::withMessages(['leave_type_id' => 'No carry-forward expiry is configured.']);
        }
        $deadline = $from->addMonths((int) $months)->subDay();
        if ($deadline->gte(today())) {
            throw ValidationException::withMessages(['leave_year' => 'Carried leave has not expired yet.']);
        }
        $count = 0;
        $visible = Employee::query()->visibleTo($actor)->select('hr_employees.id');
        foreach (LeaveTransaction::query()->where(['leave_type_id' => $type->id, 'leave_year' => $year, 'entry_type' => 'carry_forward'])->whereIn('employee_id', $visible)->get() as $carried) {
            $key = "carry-expiry|{$carried->employee_id}|{$type->id}|{$year}";
            $used = -1 * (float) LeaveTransaction::query()->where(['employee_id' => $carried->employee_id, 'leave_type_id' => $type->id, 'leave_year' => $year])
                ->whereIn('entry_type', ['consumption', 'restoration'])->whereDate('effective_date', '<=', $deadline)->sum('days');
            $unused = round($carried->days - max(0, $used), 2);
            if ($unused <= 0 || LeaveTransaction::query()->where('dedupe_key', $key)->exists()) {
                continue;
            }
            LeaveTransaction::query()->create(['employee_id' => $carried->employee_id, 'leave_type_id' => $type->id, 'leave_year' => $year, 'entry_type' => 'expiry',
                'days' => -$unused, 'effective_date' => $deadline, 'note' => 'Carried leave expired', 'dedupe_key' => $key, 'created_by' => $actor->id]);
            $count++;
        }
        $this->audit->record('leave.balance.carried_expired', $type, null, ['year' => $year, 'employees' => $count], $actor, $type->name);

        return $count;
    }
}
