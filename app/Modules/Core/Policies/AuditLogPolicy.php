<?php

namespace App\Modules\Core\Policies;

use App\Models\User;

class AuditLogPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('core.audit.view');
    }
}
