<?php

namespace App\Modules\Organisation\Services;

use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Organisation\Models\Company;
use App\Support\FinancialYear;
use Illuminate\Database\QueryException;

/**
 * The authoritative source of company settings. Values come from the active
 * `companies` record; config/tex.php supplies bootstrap defaults only when no
 * company exists yet (a fresh install before OrganisationSeeder has run).
 * Nothing else may read company name, currency or financial-year rules from config.
 */
class CompanySettings
{
    private ?Company $company = null;

    private bool $loaded = false;

    public function current(): ?Company
    {
        if (! $this->loaded) {
            try {
                $this->company = Company::query()->where('is_active', true)->orderBy('id')->first();
            } catch (QueryException) {
                $this->company = null; // schema not migrated yet
            }
            $this->loaded = true;
        }

        return $this->company;
    }

    public function requireCurrent(): Company
    {
        return $this->current() ?? throw new DomainException('No active company is configured. Run the OrganisationSeeder or create the company first.');
    }

    /** Drop the in-memory copy after the company changed. */
    public function forget(): void
    {
        $this->company = null;
        $this->loaded = false;
    }

    public function name(): string
    {
        return $this->current()?->name ?? (string) config('tex.company.name');
    }

    public function abbreviation(): string
    {
        return $this->current()?->code ?? (string) config('tex.company.abbreviation');
    }

    public function currency(): string
    {
        return $this->current()?->currency_code ?? (string) config('tex.currency.code');
    }

    public function timezone(): string
    {
        return $this->current()?->timezone ?? (string) config('app.timezone');
    }

    /** Financial-year boundary rules of the company (1 April – 31 March for Bluetex). */
    public function financialYearRule(): FinancialYear
    {
        $c = $this->current();

        return $c
            ? new FinancialYear($c->fy_start_month, $c->fy_start_day)
            : FinancialYear::fromConfig();
    }
}
