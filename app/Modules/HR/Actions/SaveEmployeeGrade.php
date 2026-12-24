<?php

namespace App\Modules\HR\Actions;

use App\Modules\HR\Models\EmployeeGrade;

class SaveEmployeeGrade extends SaveHrMaster
{
    protected function model(): string
    {
        return EmployeeGrade::class;
    }

    protected function table(): string
    {
        return 'hr_employee_grades';
    }
}
