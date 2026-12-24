<?php

namespace App\Modules\HR\Models;

/** Deactivating a master only stops new use; existing employees keep their value. */
class EmploymentType extends HrMaster
{
    protected $table = 'hr_employment_types';
}
