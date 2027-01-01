<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\Organisation\Services\AccessScope;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Models\Slip;
use App\Modules\Payroll\Services\PayrollCalculator;
use App\Modules\Payroll\Services\PayrollSettings;
use App\Modules\Payroll\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** Creates or recalculates the DRAFT slips of a period. Finalised slips are never touched. */
class GeneratePayroll
{
    public function __construct(
        private readonly PayrollCalculator $calculator,
        private readonly PayrollSettings $settings,
        private readonly AccessScope $scope,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<int>  $employeeIds  empty = everybody in scope (and in the division, if given)
     * @return array{run: PayrollRun, slips: int, skipped: int}
     */
    public function execute(User $actor, string $month, ?int $divisionId = null, array $employeeIds = []): array
    {
        Gate::forUser($actor)->authorize('payroll.runs.generate');
        Validator::make(['month' => $month], ['month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']])->validate();
        if ($divisionId !== null && ! $this->scope->allowsDivision($actor, $divisionId)) {
            throw new AuthorizationException('That division is outside your access.');
        }
        [$start, $end] = $this->settings->period($month);
        if ($start->isFuture()) {
            throw new DomainException('This period has not started.');
        }

        $run = PayrollRun::query()->where(['status' => 'draft', 'division_id' => $divisionId])->whereDate('period_start', $start)->first()
            ?? PayrollRun::query()->create(['period_start' => $start->toDateString(), 'period_end' => $end->toDateString(), 'division_id' => $divisionId, 'created_by' => $actor->id]);

        $employees = Employee::query()->visibleTo($actor)->with(['division:id,name', 'department:id,name', 'designation:id,name', 'epf'])
            ->whereDate('date_of_joining', '<=', $end)->where(fn ($q) => $q->whereNull('last_working_date')->orWhereDate('last_working_date', '>=', $start))
            // Someone who has left without a last working date cannot be paid automatically.
            ->where(fn ($q) => $q->where('status', 'active')->orWhereNotNull('last_working_date'))
            ->when($divisionId, fn ($q) => $q->where('hr_employees.division_id', $divisionId))
            ->when($employeeIds, fn ($q) => $q->whereIn('hr_employees.id', $employeeIds))->orderBy('hr_employees.id')->get();

        $done = $skipped = 0;
        foreach ($employees as $employee) {
            $this->slip($run, $employee, $start, $end) ? $done++ : $skipped++;
        }
        $this->audit->record('payroll.run.generated', $run, null, ['period' => $run->label(), 'slips' => $done, 'skipped' => $skipped], $actor, $run->label());

        return ['run' => $run, 'slips' => $done, 'skipped' => $skipped];
    }

    private function slip(PayrollRun $run, Employee $employee, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return DB::transaction(function () use ($run, $employee, $start, $end) {
            Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $key = "{$employee->id}|{$start->toDateString()}";
            // Any live slip covering these dates counts, even if the cycle setting has changed since.
            $live = Slip::query()->where('employee_id', $employee->id)->whereIn('status', ['draft', 'finalised'])
                ->whereDate('period_start', '<=', $end)->whereDate('period_end', '>=', $start)->get();
            if ($live->contains(fn (Slip $s) => $s->status === 'finalised' || $s->run_id !== $run->id)) {
                return false;
            }
            $result = $this->calculator->calculate($employee, $start, $end);
            $slip = $live->first() ?? new Slip(['run_id' => $run->id, 'employee_id' => $employee->id, 'period_start' => $start->toDateString(), 'period_end' => $end->toDateString(), 'active_key' => $key]);
            $manual = $slip->exists ? $slip->allocations()->where('basis', 'manual')->pluck('percent', 'division_id')->all() : [];
            $slip->fill(['division_id' => $employee->division_id, 'department_id' => $employee->department_id, 'salary_type' => $result['salary_type'], 'currency_code' => $result['currency'],
                'basic' => $result['basic'], 'overtime' => $result['overtime'], 'gross' => $result['gross'], 'deductions' => $result['deductions'], 'net' => $result['net'],
                'employer' => $result['employer'], 'cost' => $result['cost'], 'snapshot' => $result['snapshot'], 'blockers' => $result['blockers'], 'warnings' => $result['warnings'],
                'fingerprint' => $result['fingerprint']])->save();
            $slip->lines()->delete();
            $slip->lines()->createMany($result['lines']);
            self::allocate($slip, $manual ?: [$slip->division_id => '100'], $manual ? 'manual' : 'home');

            return true;
        });
    }

    /** Splits the employer cost by percentage; the last part takes the rounding difference so it always reconciles. */
    public static function allocate(Slip $slip, array $percentages, string $basis): void
    {
        $slip->allocations()->delete();
        $percentages = array_filter($percentages, fn ($p, $division) => $division && (float) $p > 0, ARRAY_FILTER_USE_BOTH);
        $left = Money::of($slip->cost);
        $i = 0;
        foreach ($percentages as $division => $percent) {
            $amount = ++$i === count($percentages) ? Money::round($left) : Money::round(Money::div(Money::mul(Money::of($slip->cost), Money::of((string) $percent)), '100'));
            $left = Money::sub($left, $amount);
            $slip->allocations()->create(['division_id' => $division, 'percent' => $percent, 'amount' => $amount, 'basis' => $basis]);
        }
    }
}
