<?php

namespace App\Modules\Organisation\Policies;

class DepartmentPolicy extends MasterPolicy
{
    protected function prefix(): string
    {
        return 'org.departments';
    }
}
