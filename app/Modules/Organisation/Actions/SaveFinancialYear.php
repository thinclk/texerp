<?php

namespace App\Modules\Organisation\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Organisation\Models\FinancialYear;
use App\Modules\Organisation\Services\CompanySettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidatorInstance;

class SaveFinancialYear
{
    public function __construct(private readonly AuditLogger $audit, private readonly CompanySettings $settings) {}

    /** @param  array{name?: string, start_date?: string, end_date?: string, is_current?: bool}  $data */
    public function execute(User $actor, array $data, ?FinancialYear $existing = null): FinancialYear
    {
        Gate::forUser($actor)->authorize($existing ? 'update' : 'create', $existing ?? FinancialYear::class);

        $company = $this->settings->requireCurrent();
        if ($existing && $existing->is_closed) {
            throw new DomainException('A closed financial year cannot be edited. Reopen it first.');
        }

        $data = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);
        $clean = Validator::make($data, [
            'name' => ['required', 'string', 'max:30', Rule::unique('financial_years', 'name')->where('company_id', $company->id)->ignore($existing?->id)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after:start_date'],
            'is_current' => ['nullable', 'boolean'],
        ])->after(function (ValidatorInstance $v) use ($data, $company, $existing) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $start = CarbonImmutable::parse($data['start_date']);
            $end = CarbonImmutable::parse($data['end_date']);

            // Boundaries follow the company's financial-year rule (1 April – 31 March for Bluetex).
            if ($start->month !== $company->fy_start_month || $start->day !== $company->fy_start_day) {
                $v->errors()->add('start_date', 'The start date must be '.CarbonImmutable::create(2001, $company->fy_start_month, $company->fy_start_day)->format('j F').' (the company financial-year rule).');
            } elseif (! $end->equalTo($start->addYear()->subDay())) {
                $v->errors()->add('end_date', 'A financial year lasts exactly one year: the end date must be '.$start->addYear()->subDay()->format('j M Y').'.');
            }

            $overlap = FinancialYear::query()->where('company_id', $company->id)
                ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))
                ->whereDate('start_date', '<=', $end->toDateString())->whereDate('end_date', '>=', $start->toDateString())->first();
            if ($overlap) {
                $v->errors()->add('start_date', "These dates overlap financial year {$overlap->name}.");
            }
        })->validate();

        return DB::transaction(function () use ($actor, $company, $existing, $clean) {
            $year = $existing ?? new FinancialYear(['company_id' => $company->id, 'is_current' => false, 'is_closed' => false]);
            $before = $existing?->auditValues();
            $wantCurrent = (bool) ($clean['is_current'] ?? false);

            $year->fill(['name' => $clean['name'], 'start_date' => $clean['start_date'], 'end_date' => $clean['end_date']]);
            if ($wantCurrent && ! $year->is_current) {
                FinancialYear::query()->where('company_id', $company->id)->where('is_current', true)->update(['is_current' => false]);
                $year->is_current = true;
            } elseif (! $wantCurrent && $year->is_current) {
                throw ValidationException::withMessages(['is_current' => 'Mark another year as current instead; a company always keeps one current year.']);
            }

            $dirty = $year->isDirty();
            $year->save();

            if (! $existing) {
                $this->audit->record('org.financial_year.created', $year, null, $year->auditValues(), $actor, $year->name);
            } elseif ($dirty) {
                [$old, $new] = $this->audit->diff($before, $year->auditValues());
                $this->audit->record('org.financial_year.updated', $year, $old, $new, $actor, $year->name);
            }

            return $year;
        });
    }
}
