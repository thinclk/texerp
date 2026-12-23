<?php

namespace App\Modules\Organisation\Actions;

use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\Location;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Validation\Rule;

class SaveLocation extends SaveMasterRecord
{
    protected function model(): string
    {
        return Location::class;
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('locations', 'code')->where('company_id', $company->id)->ignore($existing?->id)],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(array_keys(config('tex.org.location_types')))],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'country' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
