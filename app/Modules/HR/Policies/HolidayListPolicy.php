<?php

namespace App\Modules\HR\Policies;

use App\Modules\Organisation\Policies\MasterPolicy;

class HolidayListPolicy extends MasterPolicy
{
    protected function prefix(): string
    {
        return 'hr.holiday-lists';
    }
}
