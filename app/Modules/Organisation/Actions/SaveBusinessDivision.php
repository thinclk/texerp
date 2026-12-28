<?php

namespace App\Modules\Organisation\Actions;

use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Validation\Rule;

class SaveBusinessDivision extends SaveMasterRecord
{
    protected function model(): string
    {
        return BusinessDivision::class;
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('business_divisions', 'code')->where('company_id', $company->id)->ignore($existing?->id)],
            'name' => ['required', 'string', 'max:150'],
            'classification' => ['required', Rule::in(array_keys(config('tex.org.division_classifications')))],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
