<?php

namespace App\Modules\HR\Models;

/** Deactivating a master only stops new use; existing employees keep their value. */
class EmploymentType extends HrMaster
{
    protected $table = 'hr_employment_types';

    protected $fillable = ['code', 'name', 'description', 'is_active', 'has_contract_period'];

    protected function casts(): array
    {
        return parent::casts() + ['has_contract_period' => 'boolean'];
    }
}
