<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\Organisation\Services\AccessScope;
use App\Modules\Payroll\Models\Loan;
use App\Modules\Payroll\Models\LoanEntry;
use App\Modules\Payroll\Models\PayrollInput;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Models\Slip;
use App\Modules\Payroll\Services\PayrollCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Finalise, reverse, record payment, allocate cost and drop a draft slip. A finalised slip is immutable: a mistake
 * is corrected by reversing the run (before payment) and generating again, or by an item in a later period.
 */
class ChangePayrollRun
{
    public function __construct(private readonly PayrollCalculator $calculator, private readonly AccessScope $scope, private readonly AuditLogger $audit) {}

    public function finalise(User $actor, PayrollRun $run): PayrollRun
    {
        return $this->locked($actor, $run, 'payroll.runs.finalise', function (PayrollRun $run, $slips) use ($actor) {
            if ($run->status !== 'draft') {
                throw new DomainException('Only a draft payroll can be finalised.');
            }
            if ($slips->isEmpty()) {
                throw new DomainException('There are no salary slips to finalise.');
            }
            if ($blocked = $slips->filter(fn (Slip $s) => $s->blockers)->count()) {
                throw new DomainException("{$blocked} salary slip(s) still have blocking problems.");
            }
            foreach ($slips as $slip) {
                $employee = Employee::query()->with(['division:id,name', 'department:id,name', 'designation:id,name', 'epf'])->lockForUpdate()->findOrFail($slip->employee_id);
                // Recalculate under the lock: what is approved must be what the data says now.
                $now = $this->calculator->calculate($employee, CarbonImmutable::parse($slip->period_start), CarbonImmutable::parse($slip->period_end));
                if ($now['fingerprint'] !== $slip->fingerprint) {
                    throw new DomainException("Data changed since the draft was generated ({$employee->display_name}). Generate the payroll again and review it.");
                }
                $slip->update(['status' => 'finalised']);
                PayrollInput::query()->whereIn('id', $now['inputs'])->update(['slip_id' => $slip->id]);
                foreach ($now['loans'] as $loanId => $amount) {
                    $loan = Loan::query()->lockForUpdate()->findOrFail($loanId);
                    $loan->entries()->create(['slip_id' => $slip->id, 'amount' => $amount, 'entry_date' => $slip->period_end, 'kind' => 'payroll', 'created_by' => $actor->id]);
                    (float) $loan->balance() <= 0 && $loan->update(['status' => 'settled']);
                }
            }
            $run->update(['status' => 'finalised', 'finalised_by' => $actor->id, 'finalised_at' => now()]);
            $this->audit->record('payroll.run.finalised', $run, null, ['period' => $run->label(), 'slips' => $slips->count()], $actor, $run->label());
        });
    }

    public function reverse(User $actor, PayrollRun $run, string $reason): PayrollRun
    {
        Validator::make(['reason' => trim($reason)], ['reason' => ['required', 'string', 'max:500']])->validate();

        return $this->locked($actor, $run, 'payroll.runs.reverse', function (PayrollRun $run, $slips) use ($actor, $reason) {
            if ($run->status !== 'finalised') {
                throw new DomainException('Only a finalised payroll can be reversed.');
            }
            if ($slips->contains(fn (Slip $s) => $s->paid_at !== null)) {
                throw new DomainException('Payment is already recorded. Correct it with an item in a later period.');
            }
            foreach ($slips as $slip) {
                Employee::query()->lockForUpdate()->findOrFail($slip->employee_id);
                foreach (LoanEntry::query()->where('slip_id', $slip->id)->where('kind', 'payroll')->get() as $entry) {
                    LoanEntry::query()->create(['loan_id' => $entry->loan_id, 'slip_id' => $slip->id, 'amount' => '-'.$entry->amount, 'entry_date' => today(), 'kind' => 'reversal', 'created_by' => $actor->id]);
                    Loan::query()->whereKey($entry->loan_id)->where('status', 'settled')->update(['status' => 'active']);
                }
                PayrollInput::query()->where('slip_id', $slip->id)->update(['slip_id' => null]);
                $slip->update(['status' => 'reversed', 'active_key' => null]);
            }
            $run->update(['status' => 'reversed', 'reversed_by' => $actor->id, 'reversed_at' => now(), 'reversal_reason' => trim($reason)]);
            $this->audit->record('payroll.run.reversed', $run, null, ['period' => $run->label(), 'reason' => trim($reason)], $actor, $run->label());
        });
    }

    public function removeSlip(User $actor, Slip $slip): void
    {
        $this->locked($actor, $slip->run, 'payroll.runs.generate', function (PayrollRun $run) use ($actor, $slip) {
            if ($run->status !== 'draft') {
                throw new DomainException('Only a draft slip can be removed.');
            }
            $run->slips()->whereKey($slip->id)->first()?->delete();
            $this->audit->record('payroll.slip.removed', $run, null, ['employee_id' => $slip->employee_id], $actor, $run->label());
        }, requireAll: false);
    }

    /** @param  array<int, string|float>  $percentages  division => percent; must add up to 100 */
    public function allocate(User $actor, Slip $slip, array $percentages): void
    {
        $percentages = array_filter($percentages, fn ($p) => (float) $p !== 0.0);
        foreach ($percentages as $division => $percent) {
            if ((float) $percent < 0 || ! is_numeric($percent) || ! $this->scope->allowsDivision($actor, (int) $division)) {
                throw ValidationException::withMessages(['allocation' => 'Use positive percentages for divisions you can access.']);
            }
        }
        if (abs(array_sum(array_map(floatval(...), $percentages)) - 100) > 0.001) {
            throw ValidationException::withMessages(['allocation' => 'The percentages must add up to 100.']);
        }
        $this->locked($actor, $slip->run, 'payroll.runs.adjust', function (PayrollRun $run) use ($actor, $slip, $percentages) {
            if ($run->status !== 'draft') {
                throw new DomainException('Cost can only be allocated while the payroll is a draft.');
            }
            GeneratePayroll::allocate($run->slips()->findOrFail($slip->id), $percentages, 'manual');
            $this->audit->record('payroll.slip.allocated', $slip, null, ['percentages' => $percentages], $actor, $run->label());
        }, requireAll: false);
    }

    /** @param  list<int>  $slipIds */
    public function markPaid(User $actor, array $slipIds, string $reference): int
    {
        Gate::forUser($actor)->authorize('payroll.runs.pay');
        Validator::make(['reference' => trim($reference)], ['reference' => ['required', 'string', 'max:150']])->validate();

        return DB::transaction(function () use ($actor, $slipIds, $reference) {
            $slips = Slip::query()->visibleTo($actor)->whereIn('id', $slipIds)->where('status', 'finalised')->whereNull('paid_at')->lockForUpdate()->get();
            foreach ($slips as $slip) {
                $slip->update(['paid_at' => now(), 'paid_by' => $actor->id, 'payment_reference' => trim($reference)]);
            }
            $slips->isNotEmpty() && $this->audit->record('payroll.slips.paid', null, null, ['slips' => $slips->pluck('id')->all(), 'reference' => trim($reference)], $actor, 'Salary payment');

            return $slips->count();
        });
    }

    /** Locks the run. Whole-run operations need every slip of it to be inside the actor's scope. */
    private function locked(User $actor, PayrollRun $run, string $permission, \Closure $change, bool $requireAll = true): PayrollRun
    {
        Gate::forUser($actor)->authorize($permission);

        return DB::transaction(function () use ($actor, $run, $change, $requireAll) {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            // Employees are locked before the first ordinary read, so the transaction's snapshot is taken
            // only after any other payroll change for them has committed (loan balances above all).
            $employeeIds = Slip::query()->where('run_id', $run->id)->lockForUpdate()->pluck('employee_id');
            Employee::query()->whereIn('id', $employeeIds)->orderBy('id')->lockForUpdate()->pluck('id');
            $slips = Slip::query()->visibleTo($actor)->where('run_id', $run->id)->orderBy('employee_id')->lockForUpdate()->get();
            if (($requireAll && $slips->count() !== $run->slips()->count()) || ($run->division_id && ! $this->scope->allowsDivision($actor, $run->division_id))) {
                throw new AuthorizationException('This payroll includes employees outside your access.');
            }
            $change($run, $slips);

            return $run;
        });
    }
}
