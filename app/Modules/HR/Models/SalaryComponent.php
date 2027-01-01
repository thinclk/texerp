<?php

namespace App\Modules\HR\Models;

class SalaryComponent extends HrMaster
{
    public const EARNING = 'earning';

    public const DEDUCTION = 'deduction';

    /** Paid by the company on top of pay: part of the employer cost, not of net pay. */
    public const EMPLOYER = 'employer';

    /** Shown on the slip only. */
    public const INFORMATION = 'information';

    protected $table = 'hr_salary_components';

    protected $fillable = ['code', 'name', 'classification', 'prorate', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_basic' => 'boolean', 'prorate' => 'boolean'];
    }
}
