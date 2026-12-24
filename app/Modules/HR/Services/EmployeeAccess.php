<?php

namespace App\Modules\HR\Services;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * One place that answers "may this user do X to this employee": the named permission AND the user's
 * division/department access scope. Actions call it; the UI never replaces it.
 */
class EmployeeAccess
{
    public function __construct(private readonly AccessScope $scope) {}

    public function inScope(User $actor, Employee $employee): bool
    {
        return $this->scope->allowsDivision($actor, $employee->division_id)
            && $this->scope->allowsDepartment($actor, (int) $employee->department_id);
    }

    public function can(User $actor, string $permission, ?Employee $employee = null): bool
    {
        return $actor->can($permission) && ($employee === null || $this->inScope($actor, $employee));
    }

    /** @throws AuthorizationException */
    public function ensure(User $actor, string $permission, ?Employee $employee = null): void
    {
        if (! $actor->can($permission)) {
            throw new AuthorizationException('You do not have permission to do that.');
        }
        if ($employee !== null && ! $this->inScope($actor, $employee)) {
            throw new AuthorizationException('That employee is outside your access scope.');
        }
    }

    /** Target division/department of a write must also lie inside the actor's scope. */
    public function ensureTarget(User $actor, ?int $divisionId, ?int $departmentId): void
    {
        if (! $this->scope->allowsDivision($actor, $divisionId) || ($departmentId !== null && ! $this->scope->allowsDepartment($actor, $departmentId))) {
            throw new AuthorizationException('That division or department is outside your access scope.');
        }
    }
}
