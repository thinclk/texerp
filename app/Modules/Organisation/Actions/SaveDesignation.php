<?php

namespace App\Modules\Organisation\Actions;

use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\Designation;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Validation\Rule;

class SaveDesignation extends SaveMasterRecord
{
    protected function model(): string
    {
        return Designation::class;
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        return [
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('designations', 'code')->ignore($existing?->id)],
            'name' => ['required', 'string', 'max:150', Rule::unique('designations', 'name')->ignore($existing?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
