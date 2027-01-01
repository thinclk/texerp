<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\Payroll\Models\Loan;
use App\Modules\Payroll\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Salary advances and loans: issue, adjust the balance with a reason, change the instalment or cancel. No accounting. */
class ManageLoan
{
    public function __construct(private readonly EmployeeAccess $access, private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $input */
    public function issue(User $actor, array $input): Loan
    {
        $money = ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:999999999999'];
        $v = Validator::make($input, [
            'employee_id' => ['required', 'integer'], 'type' => ['required', Rule::in(array_keys(Loan::TYPES))],
            'principal' => $money, 'installment' => [...$money, 'lte:principal'],
            'issue_date' => ['required', 'date'], 'deduct_from' => ['required', 'date', 'after_or_equal:issue_date'],
            'note' => ['nullable', 'string', 'max:500'],
        ])->validate();
        $employee = Employee::query()->findOrFail($v['employee_id']);
        $this->access->ensure($actor, 'payroll.loans.manage', $employee);
        $loan = Loan::query()->create($v + ['status' => 'active', 'created_by' => $actor->id]);
        $this->audit->record('payroll.loan.issued', $loan, null, ['type' => $loan->type], $actor, $employee->label());

        return $loan;
    }

    /** Reduces the balance (a repayment outside payroll or a write-off). */
    public function adjust(User $actor, Loan $loan, string $amount, string $note): void
    {
        Validator::make(compact('amount', 'note'), ['amount' => ['required', 'numeric', 'decimal:0,2', 'not_in:0'], 'note' => ['required', 'string', 'max:255']])->validate();
        $this->change($actor, $loan, function (Loan $l) use ($actor, $amount, $note) {
            $after = Money::sub($l->balance(), Money::of($amount));
            if (Money::cmp($after, '0') < 0) {
                throw ValidationException::withMessages(['amount' => 'That is more than the balance.']);
            }
            $l->entries()->create(['amount' => $amount, 'entry_date' => today(), 'kind' => 'adjustment', 'note' => $note, 'created_by' => $actor->id]);
            $l->update(['status' => Money::isZero($after) ? 'settled' : 'active']);
        }, 'adjusted');
    }

    public function reschedule(User $actor, Loan $loan, string $installment): void
    {
        Validator::make(compact('installment'), ['installment' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'lte:999999999999']])->validate();
        $this->change($actor, $loan, fn (Loan $l) => $l->update(['installment' => $installment]), 'rescheduled');
    }

    /** Only a loan with nothing recovered can be cancelled; otherwise adjust the balance. */
    public function cancel(User $actor, Loan $loan): void
    {
        $this->change($actor, $loan, function (Loan $l) {
            if ($l->entries()->exists()) {
                throw new DomainException('Money has already been recovered. Adjust the balance instead.');
            }
            $l->update(['status' => 'cancelled']);
        }, 'cancelled');
    }

    private function change(User $actor, Loan $loan, \Closure $change, string $event): void
    {
        DB::transaction(function () use ($actor, $loan, $change, $event) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($loan->employee_id);
            $this->access->ensure($actor, 'payroll.loans.manage', $employee);
            $locked = Loan::query()->lockForUpdate()->findOrFail($loan->id);
            if ($locked->status !== 'active') {
                throw new DomainException('This advance or loan is closed.');
            }
            $change($locked);
            $this->audit->record("payroll.loan.{$event}", $locked, null, ['type' => $locked->type], $actor, $employee->label());
        });
    }
}
