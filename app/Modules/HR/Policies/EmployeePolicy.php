<?php

namespace App\Modules\HR\Policies;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;

/** Permission AND the viewer's division / department scope. Super Administrators pass through Gate::before. */
class EmployeePolicy
{
    public function __construct(private readonly EmployeeAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('hr.employees.view');
    }

    public function view(User $actor, Employee $employee): bool
    {
        return $this->access->can($actor, 'hr.employees.view', $employee);
    }

    public function create(User $actor): bool
    {
        return $actor->can('hr.employees.create');
    }

    public function update(User $actor, Employee $employee): bool
    {
        return $this->access->can($actor, 'hr.employees.update', $employee);
    }
}
