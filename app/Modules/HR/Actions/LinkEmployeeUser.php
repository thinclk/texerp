<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\EmployeeTimeline;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Links (or, with null, unlinks) an existing user account. Grants NO permissions; one user <-> one employee. */
class LinkEmployeeUser
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EmployeeAccess $access,
        private readonly EmployeeTimeline $timeline,
    ) {}

    public function execute(User $actor, Employee $employee, ?int $userId): Employee
    {
        $this->access->ensure($actor, 'hr.employees.link-user', $employee);
        $user = $userId === null ? null : User::query()->find($userId);
        if ($userId !== null) {
            if (! $user) {
                throw new DomainException('That user account does not exist.');
            }
            Gate::forUser($actor)->authorize('view', $user);
        }

        return DB::transaction(function () use ($actor, $employee, $user) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            if ($user && Employee::withTrashed()->where('user_id', $user->id)->where('id', '!=', $employee->id)->exists()) {
                throw new DomainException('That user account is already linked to another employee.');
            }
            $previous = $employee->user_id;
            if ($previous === $user?->id) {
                return $employee;
            }
            $employee->forceFill(['user_id' => $user?->id, 'updated_by' => $actor->id])->save();

            $this->timeline->record($employee, 'user_link_changed', $user ? 'User account linked' : 'User account unlinked', actor: $actor);
            $this->audit->record('hr.employee.user_link_changed', $employee,
                ['user' => $previous ? User::query()->whereKey($previous)->value('username') : null], ['user' => $user?->username], $actor, $employee->label());

            return $employee;
        });
    }
}
