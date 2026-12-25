<?php

namespace App\Modules\HR\Actions;

use App\Modules\HR\Models\EmploymentType;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\OrgModel;

class SaveEmploymentType extends SaveHrMaster
{
    protected function model(): string
    {
        return EmploymentType::class;
    }

    protected function table(): string
    {
        return 'hr_employment_types';
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        return parent::rules($existing, $company) + ['has_contract_period' => ['sometimes', 'boolean']];
    }
}
