<?php

namespace App\Modules\HR\Models;

class SalaryComponent extends HrMaster
{
    public const EARNING = 'earning';

    public const DEDUCTION = 'deduction';

    protected $table = 'hr_salary_components';

    protected $fillable = ['code', 'name', 'classification', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_basic' => 'boolean'];
    }
}
