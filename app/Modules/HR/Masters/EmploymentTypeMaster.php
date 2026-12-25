<?php

namespace App\Modules\HR\Masters;

use App\Modules\HR\Actions\SaveEmploymentType;
use App\Modules\HR\Models\EmploymentType;

class EmploymentTypeMaster extends HrMaster
{
    public static function key(): string
    {
        return 'employment-types';
    }

    public static function model(): string
    {
        return EmploymentType::class;
    }

    public static function title(): string
    {
        return 'Employment Types';
    }

    public static function noun(): string
    {
        return 'employment type';
    }

    public static function saveAction(): string
    {
        return SaveEmploymentType::class;
    }

    public static function fields(): array
    {
        return [...parent::fields(), ['name' => 'has_contract_period', 'label' => 'Has a contract period', 'type' => 'checkbox', 'hint' => 'Employees of this type get contract start and end dates.']];
    }
}
