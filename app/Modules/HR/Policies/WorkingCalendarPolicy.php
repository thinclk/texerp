<?php

namespace App\Modules\HR\Policies;

use App\Modules\Organisation\Policies\MasterPolicy;

class WorkingCalendarPolicy extends MasterPolicy
{
    protected function prefix(): string
    {
        return 'hr.working-calendars';
    }
}
