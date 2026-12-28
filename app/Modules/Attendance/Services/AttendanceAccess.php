<?php

namespace App\Modules\Attendance\Services;

use App\Models\User;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Auth\Access\AuthorizationException;

/** Permission plus organisation scope for attendance. Employee-level checks reuse HR's EmployeeAccess. */
class AttendanceAccess
{
    public function __construct(private readonly AccessScope $scope, private readonly EmployeeAccess $employees) {}

    /** Events that cannot be attributed to an employee could belong to anyone, so they need an unrestricted user. */
    public function seesUnmatched(User $user): bool
    {
        return $user->can('attendance.checkins.unmatched') && $this->scope->isUnrestricted($user);
    }

    /** @throws AuthorizationException */
    public function ensureUnmatched(User $user): void
    {
        if (! $this->seesUnmatched($user)) {
            throw new AuthorizationException('Unmatched check-ins need dedicated access without a division or department restriction.');
        }
    }

    /** A file may contain any employee, so importing is limited to unrestricted users. */
    public function ensureImport(User $user): void
    {
        $this->employees->ensure($user, 'attendance.checkins.import');
        if (! $this->scope->isUnrestricted($user)) {
            throw new AuthorizationException('Importing needs access to every division and department, because a file can contain any employee.');
        }
    }
}
