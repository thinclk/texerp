<?php

namespace App\Modules\HR\Actions;

use App\Modules\HR\Models\SalaryComponent;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Validation\Rule;

class SaveSalaryComponent extends SaveHrMaster
{
    protected function model(): string
    {
        return SalaryComponent::class;
    }

    protected function table(): string
    {
        return 'hr_salary_components';
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        return parent::rules($existing, $company) + [
            'classification' => ['required', Rule::in([SalaryComponent::EARNING, SalaryComponent::DEDUCTION, SalaryComponent::EMPLOYER, SalaryComponent::INFORMATION])],
            'prorate' => ['sometimes', 'boolean'],
        ];
    }
}
