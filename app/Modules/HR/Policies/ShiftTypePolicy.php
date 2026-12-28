<?php

namespace App\Modules\HR\Policies;

use App\Modules\Organisation\Policies\MasterPolicy;

class ShiftTypePolicy extends MasterPolicy
{
    protected function prefix(): string
    {
        return 'hr.shift-types';
    }
}
