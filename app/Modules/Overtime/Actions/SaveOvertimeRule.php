<?php

namespace App\Modules\Overtime\Actions;

use App\Modules\HR\Actions\SaveHrMaster;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\OrgModel;
use App\Modules\Overtime\Models\OvertimeRule;
use Illuminate\Validation\Rule;

class SaveOvertimeRule extends SaveHrMaster
{
    protected function model(): string
    {
        return OvertimeRule::class;
    }

    protected function table(): string
    {
        return 'hr_overtime_rules';
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        $minutes = ['nullable', 'integer', 'min:0', 'max:1440'];

        return parent::rules($existing, $company) + [
            'category' => ['required', Rule::in(array_keys(OvertimeRule::CATEGORIES))],
            'effective_from' => ['required', 'date'],
            'division_id' => ['nullable', 'integer', Rule::exists('business_divisions', 'id')],
            'employment_type_id' => ['nullable', 'integer', Rule::exists('hr_employment_types', 'id')],
            'minimum_minutes' => $minutes,
            'grace_minutes' => $minutes,
            'rounding_minutes' => ['nullable', 'integer', 'min:1', 'max:240'],
            'rounding_mode' => ['required', Rule::in(array_keys(OvertimeRule::ROUNDING))],
            'max_daily_minutes' => $minutes,
            'multiplier' => ['nullable', 'numeric', 'min:0', 'max:10', 'decimal:0,2'],
        ];
    }
}
