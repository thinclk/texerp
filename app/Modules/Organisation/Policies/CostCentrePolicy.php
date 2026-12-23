<?php

namespace App\Modules\Organisation\Policies;

class CostCentrePolicy extends MasterPolicy
{
    protected function prefix(): string
    {
        return 'org.cost-centres';
    }
}
