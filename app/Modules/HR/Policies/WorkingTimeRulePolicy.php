<?php

namespace App\Modules\HR\Policies;

use App\Modules\Organisation\Policies\MasterPolicy;

class WorkingTimeRulePolicy extends MasterPolicy
{
    protected function prefix(): string
    {
        return 'hr.working-time-rules';
    }
}
