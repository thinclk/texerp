<?php

namespace App\Modules\Organisation\Policies;

class DesignationPolicy extends MasterPolicy
{
    protected function prefix(): string
    {
        return 'org.designations';
    }
}
