<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\SalaryComponent;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\Payroll\Models\PayrollInput;
use App\Support\PeriodLocks;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Manual earnings, deductions, piece counts and commission. Entered by one person, approved by another. */
class ManagePayrollInput
{
    public function __construct(private readonly EmployeeAccess $access, private readonly PeriodLocks $locks, private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $input */
    public function save(User $actor, array $input): PayrollInput
    {
        $v = Validator::make(array_map(fn ($x) => $x === '' ? null : $x, $input), [
            'employee_id' => ['required', 'integer'],
            'date' => ['required', 'date'],
            'kind' => ['required', Rule::in(array_keys(PayrollInput::KINDS))],
            'salary_component_id' => ['nullable', 'required_if:kind,earning,deduction', 'integer', Rule::exists('hr_salary_components', 'id')->where('is_active', true)],
            'quantity' => ['nullable', 'required_if:kind,piece', 'numeric', 'gt:0', 'decimal:0,3', 'max:999999999'],
            'amount' => ['nullable', 'required_unless:kind,piece', 'numeric', 'gt:0', 'decimal:0,2', 'max:999999999999'],
            'note' => ['required', 'string', 'max:255'],
        ])->validate();
        $employee = Employee::query()->findOrFail($v['employee_id']);
        $this->access->ensure($actor, 'payroll.inputs.manage', $employee);
        $this->locks->ensureOpen($employee->id, $v['date'], $v['date']);
        if (in_array($v['kind'], ['earning', 'deduction'], true)) {
            $class = SalaryComponent::query()->findOrFail($v['salary_component_id'])->classification;
            if ($class !== $v['kind']) {
                throw ValidationException::withMessages(['salary_component_id' => "Select a component that is an {$v['kind']}."]);
            }
        } else {
            $v['salary_component_id'] = null;
        }
        $v['kind'] === 'piece' ? $v['amount'] = null : $v['quantity'] = null;

        $item = PayrollInput::query()->create($v + ['status' => 'pending', 'created_by' => $actor->id]);
        $this->audit->record('payroll.input.created', $item, null, ['kind' => $item->kind, 'date' => $v['date']], $actor, $employee->label());

        return $item;
    }

    public function approve(User $actor, PayrollInput $item): void
    {
        $this->change($actor, $item, 'payroll.inputs.approve', function (PayrollInput $i, Employee $employee) use ($actor) {
            if ($i->status !== 'pending') {
                throw new DomainException('Only a pending item can be approved.');
            }
            if ($i->created_by === $actor->id || $employee->user_id === $actor->id) {
                throw new AuthorizationException('You cannot approve an item you entered or one for yourself.');
            }
            $i->update(['status' => 'approved', 'approved_by' => $actor->id]);
        }, 'approved');
    }

    public function cancel(User $actor, PayrollInput $item): void
    {
        $this->change($actor, $item, 'payroll.inputs.manage', function (PayrollInput $i) {
            if ($i->slip_id !== null || $i->status === 'cancelled') {
                throw new DomainException('This item is already used or cancelled.');
            }
            $i->update(['status' => 'cancelled']);
        }, 'cancelled');
    }

    private function change(User $actor, PayrollInput $item, string $permission, \Closure $change, string $event): void
    {
        DB::transaction(function () use ($actor, $item, $permission, $change, $event) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($item->employee_id);
            $this->access->ensure($actor, $permission, $employee);
            $locked = PayrollInput::query()->lockForUpdate()->findOrFail($item->id);
            $change($locked, $employee);
            $this->audit->record("payroll.input.{$event}", $locked, null, ['kind' => $locked->kind], $actor, $employee->label());
        });
    }
}
