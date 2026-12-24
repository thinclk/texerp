<?php

namespace App\Modules\HR\Actions;

use App\Modules\HR\Models\EmploymentType;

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
}
