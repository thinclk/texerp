<?php

namespace App\Modules\Organisation\Policies;

class BusinessDivisionPolicy extends MasterPolicy
{
    protected function prefix(): string
    {
        return 'org.divisions';
    }
}
