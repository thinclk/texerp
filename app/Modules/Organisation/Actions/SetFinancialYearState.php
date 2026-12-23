<?php

namespace App\Modules\Organisation\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Organisation\Models\FinancialYear;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Open / close a financial year, or make it the current one. This only records the state;
 * the actual posting locks arrive with the accounting module, which will consult these flags.
 */
class SetFinancialYearState
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function close(User $actor, FinancialYear $year): FinancialYear
    {
        return $this->change($actor, $year, 'closed', function (FinancialYear $y) {
            if ($y->is_current) {
                throw new DomainException('The current financial year cannot be closed. Make another year current first.');
            }
            $y->is_closed = true;
        });
    }

    public function reopen(User $actor, FinancialYear $year): FinancialYear
    {
        return $this->change($actor, $year, 'reopened', fn (FinancialYear $y) => $y->is_closed = false);
    }

    public function makeCurrent(User $actor, FinancialYear $year): FinancialYear
    {
        return $this->change($actor, $year, 'made_current', function (FinancialYear $y) {
            if ($y->is_closed) {
                throw new DomainException('A closed financial year cannot be made current. Reopen it first.');
            }
            FinancialYear::query()->where('company_id', $y->company_id)->where('is_current', true)->update(['is_current' => false]);
            $y->is_current = true;
        });
    }

    private function change(User $actor, FinancialYear $year, string $event, callable $mutate): FinancialYear
    {
        Gate::forUser($actor)->authorize('close', $year);

        return DB::transaction(function () use ($actor, $year, $event, $mutate) {
            $year = FinancialYear::query()->lockForUpdate()->findOrFail($year->id);
            $before = $year->auditValues();
            $mutate($year);
            if (! $year->isDirty()) {
                return $year;
            }
            $year->save();

            [$old, $new] = $this->audit->diff($before, $year->auditValues());
            $this->audit->record("org.financial_year.{$event}", $year, $old, $new, $actor, $year->name);

            return $year;
        });
    }
}
