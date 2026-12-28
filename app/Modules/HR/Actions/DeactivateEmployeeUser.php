<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Actions\Users\ChangeUserStatus;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;

/** The explicit "employee has left: switch their login off" step. Needs BOTH the HR and the user-management permission. */
class DeactivateEmployeeUser
{
    public function __construct(private readonly EmployeeAccess $access, private readonly ChangeUserStatus $changeStatus) {}

    public function execute(User $actor, Employee $employee): User
    {
        $this->access->ensure($actor, 'hr.employees.deactivate-user', $employee);
        $user = $employee->user_id ? User::query()->find($employee->user_id) : null;
        if (! $user) {
            throw new DomainException('This employee has no linked user account.');
        }
        if (! $employee->status->isLeaver() && $employee->status->value !== 'inactive') {
            throw new DomainException('Only deactivate the account of an employee who has left or is inactive.');
        }

        // ChangeUserStatus authorises core.users.deactivate, protects the last Super Administrator and revokes sessions.
        return $this->changeStatus->execute($actor, $user, UserStatus::Inactive);
    }
}
