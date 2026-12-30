<?php

namespace App\Modules\Overtime\Policies;

use App\Modules\Organisation\Policies\MasterPolicy;

class OvertimeRulePolicy extends MasterPolicy
{
    protected function prefix(): string
    {
        return 'overtime.rules';
    }
}
