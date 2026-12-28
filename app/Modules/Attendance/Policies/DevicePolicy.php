<?php

namespace App\Modules\Attendance\Policies;

use App\Models\User;
use App\Modules\Organisation\Models\OrgModel;
use App\Modules\Organisation\Policies\MasterPolicy;

class DevicePolicy extends MasterPolicy
{
    protected function prefix(): string
    {
        return 'attendance.devices';
    }

    public function map(User $actor, OrgModel $record): bool
    {
        return $actor->can($this->prefix().'.map') && $this->view($actor, $record);
    }
}
