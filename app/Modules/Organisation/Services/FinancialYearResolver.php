<?php

namespace App\Modules\Organisation\Services;

use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Organisation\Models\FinancialYear;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Resolves the financial year a TRANSACTION DATE belongs to. The date is always an
 * explicit argument: historical documents must never be assigned to a year because of
 * today's date. (The company's current year is a separate, explicit concept: current().)
 */
class FinancialYearResolver
{
    public function __construct(private readonly CompanySettings $company) {}

    public function forDate(CarbonInterface|string $date, ?int $companyId = null): ?FinancialYear
    {
        $day = Carbon::parse($date)->toDateString();

        return FinancialYear::query()
            ->where('company_id', $companyId ?? $this->company->current()?->id)
            ->whereDate('start_date', '<=', $day)
            ->whereDate('end_date', '>=', $day)
            ->first();
    }

    public function forDateOrFail(CarbonInterface|string $date, ?int $companyId = null): FinancialYear
    {
        return $this->forDate($date, $companyId)
            ?? throw new DomainException('No financial year is defined for '.Carbon::parse($date)->format('j M Y').'.');
    }

    /** A date may be posted to only if its year exists and is open. */
    public function openForDateOrFail(CarbonInterface|string $date, ?int $companyId = null): FinancialYear
    {
        $year = $this->forDateOrFail($date, $companyId);
        if ($year->is_closed) {
            throw new DomainException("Financial year {$year->name} is closed.");
        }

        return $year;
    }

    /** The year marked as current by an administrator (not derived from the clock). */
    public function current(?int $companyId = null): ?FinancialYear
    {
        return FinancialYear::query()->where('company_id', $companyId ?? $this->company->current()?->id)->where('is_current', true)->first();
    }
}
