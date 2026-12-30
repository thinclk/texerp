<?php

namespace App\Modules\Leave\Policies;

use App\Modules\Organisation\Policies\MasterPolicy;

class LeaveTypePolicy extends MasterPolicy
{
    protected function prefix(): string
    {
        return 'leave.types';
    }
}
