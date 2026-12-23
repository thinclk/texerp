<?php

namespace App\Modules\Organisation\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Services\CompanySettings;
use DateTimeZone;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidatorInstance;

class UpdateCompany
{
    /** Changing these after the books have been touched would silently reinterpret history. */
    private const FROZEN_AFTER_POSTING = ['currency_code', 'fy_start_month', 'fy_start_day', 'timezone'];

    public function __construct(private readonly AuditLogger $audit, private readonly CompanySettings $settings) {}

    public function execute(User $actor, Company $company, array $data): Company
    {
        Gate::forUser($actor)->authorize('update', $company);

        $data = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);
        if (isset($data['code'])) {
            $data['code'] = Str::upper($data['code']);
        }
        if (isset($data['currency_code'])) {
            $data['currency_code'] = Str::upper($data['currency_code']);
        }

        $clean = Validator::make($data, [
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('companies', 'code')->ignore($company->id)],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'tax_references' => ['nullable', 'string', 'max:1000'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'website' => ['nullable', 'url', 'max:200'],
            'country' => ['nullable', 'string', 'max:100'],
            'currency_code' => ['required', 'regex:/^[A-Z]{3}$/'],
            'timezone' => ['required', Rule::in(DateTimeZone::listIdentifiers())],
            'fy_start_month' => ['required', 'integer', 'between:1,12'],
            'fy_start_day' => ['required', 'integer', 'between:1,31'],
        ])->after(function (ValidatorInstance $v) use ($data) {
            // Day must exist in that month in a common year (so a 29 Feb start can never occur).
            if ($v->errors()->isEmpty() && ! checkdate((int) $data['fy_start_month'], (int) $data['fy_start_day'], 2001)) {
                $v->errors()->add('fy_start_day', 'That day does not exist in the chosen month.');
            }
        })->validate();

        $clean['fy_start_month'] = (int) $clean['fy_start_month'];
        $clean['fy_start_day'] = (int) $clean['fy_start_day'];

        return DB::transaction(function () use ($actor, $company, $clean) {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $before = $company->auditValues();
            $company->fill($clean);

            if ($company->isAccountingLocked()) {
                $frozen = array_intersect(self::FROZEN_AFTER_POSTING, array_keys($company->getDirty()));
                if ($frozen !== []) {
                    throw new DomainException('Accounting has started, so '.implode(', ', array_map(fn ($f) => str_replace('_', ' ', $f), $frozen)).' can no longer be changed.');
                }
            }
            if (! $company->isDirty()) {
                return $company;
            }

            $company->save();
            $this->settings->forget();

            [$old, $new] = $this->audit->diff($before, $company->auditValues());
            $this->audit->record('org.company.updated', $company, Arr::except($old, []), $new, $actor, $company->name);

            return $company;
        });
    }
}
