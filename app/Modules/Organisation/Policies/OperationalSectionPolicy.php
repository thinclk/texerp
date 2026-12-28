<?php

namespace App\Modules\Organisation\Policies;

class OperationalSectionPolicy extends MasterPolicy
{
    protected function prefix(): string
    {
        return 'org.sections';
    }
}
