<?php

namespace App\Modules\HR\Services;

use App\Modules\Core\Exceptions\DomainException;
use App\Modules\HR\Enums\SeriesKey;
use App\Modules\HR\Models\EmployeeCode;
use App\Modules\HR\Models\EmployeeEpf;
use App\Modules\HR\Models\EpfHistory;
use App\Modules\HR\Models\NumberingSeries;
use App\Modules\Organisation\Models\Company;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Configurable numbering for employee codes and EPF membership numbers.
 *
 *  - next() consumes a number under a row lock inside a transaction and SKIPS any number that was ever used
 *    (codes are never reused), so concurrent requests, manual entries and a stale counter cannot collide.
 *  - register() moves the counter past a manually entered code of the same series.
 *  - Numbers are strings; leading zeros are preserved by padding to the series width.
 *  - A generated number is only a suggestion until a person records it; for EPF it never proves registration.
 */
class NumberingService
{
    private const MAX_SKIP = 100000;

    public function series(Company $company, SeriesKey $key): NumberingSeries
    {
        $where = ['company_id' => $company->id, 'series_key' => $key->value];
        try {
            return NumberingSeries::query()->where($where)->first() ?? NumberingSeries::query()->create($where + $key->defaults() + ['next_number' => 1]);
        } catch (UniqueConstraintViolationException) {
            return NumberingSeries::query()->where($where)->firstOrFail(); // lost a creation race
        }
    }

    /** Consume and return the next free number. Call inside the transaction that records it. */
    public function next(Company $company, SeriesKey $key): string
    {
        return DB::transaction(function () use ($company, $key) {
            $series = NumberingSeries::query()->lockForUpdate()->findOrFail($this->series($company, $key)->id);
            [$number, $code] = $this->firstFree($series, $key);
            $series->next_number = $number + 1;
            $series->save();

            return $code;
        });
    }

    /** The number that would be issued now, without consuming it (a suggestion). */
    public function peek(Company $company, SeriesKey $key): string
    {
        return $this->firstFree($this->series($company, $key), $key)[1];
    }

    /** After a code was entered by hand: if it belongs to the series and is at/after the counter, move the counter past it. */
    public function register(Company $company, SeriesKey $key, string $code): void
    {
        DB::transaction(function () use ($company, $key, $code) {
            $series = NumberingSeries::query()->lockForUpdate()->findOrFail($this->series($company, $key)->id);
            $number = $series->numberOf($code);
            if ($number !== null && $number >= $series->next_number) {
                $series->next_number = $number + 1;
                $series->save();
            }
        });
    }

    /** Employee codes: tries both employee series (a code belongs to at most one prefix). */
    public function registerEmployeeCode(Company $company, string $code): void
    {
        $this->register($company, SeriesKey::TemporaryEmployee, $code);
        $this->register($company, SeriesKey::PermanentEmployee, $code);
    }

    public function isTaken(int $companyId, SeriesKey $key, string $code): bool
    {
        if ($key === SeriesKey::EpfNumber) {
            return EmployeeEpf::query()->where('company_id', $companyId)->where('membership_number', $code)->exists()
                || EpfHistory::query()->where('company_id', $companyId)->where('membership_number', $code)->exists();
        }

        return EmployeeCode::query()->where('company_id', $companyId)->where('code', $code)->exists();
    }

    /** @return array{0: int, 1: string} */
    private function firstFree(NumberingSeries $series, SeriesKey $key): array
    {
        $n = max(1, (int) $series->next_number);
        for ($i = 0; $i < self::MAX_SKIP; $i++, $n++) {
            $code = $series->format($n);
            if (! $this->isTaken($series->company_id, $key, $code)) {
                return [$n, $code];
            }
        }

        throw new DomainException('No free number could be found in the '.$key->label().' series.');
    }
}
