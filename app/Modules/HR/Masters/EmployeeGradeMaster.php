<?php

namespace App\Modules\HR\Masters;

use App\Modules\HR\Actions\SaveEmployeeGrade;
use App\Modules\HR\Models\EmployeeGrade;

class EmployeeGradeMaster extends HrMaster
{
    public static function key(): string
    {
        return 'employee-grades';
    }

    public static function model(): string
    {
        return EmployeeGrade::class;
    }

    public static function title(): string
    {
        return 'Employee Grades';
    }

    public static function noun(): string
    {
        return 'employee grade';
    }

    public static function saveAction(): string
    {
        return SaveEmployeeGrade::class;
    }
}
