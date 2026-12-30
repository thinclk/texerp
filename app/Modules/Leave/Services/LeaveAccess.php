<?php

namespace App\Modules\Leave\Services;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use Illuminate\Auth\Access\AuthorizationException;

/** HR acts through a permission and scope; an employee with a linked account may act on their own leave. */
class LeaveAccess
{
    public function __construct(private readonly EmployeeAccess $employees) {}

    public function isSelf(User $actor, Employee $employee): bool
    {
        return $employee->user_id === $actor->id && $actor->can('leave.self.use');
    }

    /** @throws AuthorizationException */
    public function ensureFor(User $actor, string $permission, Employee $employee): void
    {
        if (! $this->isSelf($actor, $employee)) {
            $this->employees->ensure($actor, $permission, $employee);
        }
    }
}
