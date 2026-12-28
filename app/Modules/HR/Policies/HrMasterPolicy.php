<?php

namespace App\Modules\HR\Policies;

use App\Modules\Organisation\Policies\MasterPolicy;

/** One policy for every HR master: hr.masters.view / create / update / deactivate. */
class HrMasterPolicy extends MasterPolicy
{
    protected function prefix(): string
    {
        return 'hr.masters';
    }
}
