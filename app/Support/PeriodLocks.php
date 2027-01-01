<?php

namespace App\Support;

use App\Modules\Core\Exceptions\DomainException;
use Closure;

/**
 * Cross-module guard: a module that finalises a period (payroll) registers a check, and modules whose records
 * feed it (attendance, leave, overtime) ask before changing anything inside that period.
 */
class PeriodLocks
{
    /** @var list<Closure(int, string, string): ?string> */
    private array $checks = [];

    /** @param  Closure(int, string, string): ?string  $check  returns why the employee's period is closed, or null */
    public function register(Closure $check): void
    {
        $this->checks[] = $check;
    }

    public function reason(int $employeeId, string $from, string $to): ?string
    {
        foreach ($this->checks as $check) {
            if ($reason = $check($employeeId, $from, $to)) {
                return $reason;
            }
        }

        return null;
    }

    /** @throws DomainException */
    public function ensureOpen(int $employeeId, string $from, string $to): void
    {
        if ($reason = $this->reason($employeeId, $from, $to)) {
            throw new DomainException($reason);
        }
    }
}
