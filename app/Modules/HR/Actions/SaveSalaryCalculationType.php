<?php

namespace App\Modules\HR\Actions;

use App\Modules\HR\Models\SalaryCalculationType;

class SaveSalaryCalculationType extends SaveHrMaster
{
    protected function model(): string
    {
        return SalaryCalculationType::class;
    }

    protected function table(): string
    {
        return 'hr_salary_calculation_types';
    }
}
