<?php

namespace App\Modules\HR\Masters;

use App\Modules\HR\Actions\SaveSalaryCalculationType;
use App\Modules\HR\Models\SalaryCalculationType;

class SalaryCalculationTypeMaster extends HrMaster
{
    public static function key(): string
    {
        return 'salary-calculation-types';
    }

    public static function model(): string
    {
        return SalaryCalculationType::class;
    }

    public static function title(): string
    {
        return 'Salary Calculation Types';
    }

    public static function noun(): string
    {
        return 'salary calculation type';
    }

    public static function saveAction(): string
    {
        return SaveSalaryCalculationType::class;
    }
}
