<?php

namespace App\Modules\Organisation\Policies;

class LocationPolicy extends MasterPolicy
{
    protected function prefix(): string
    {
        return 'org.locations';
    }
}
