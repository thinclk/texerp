<?php

namespace App\Modules\Attendance\Support;

class NoLeave implements LeaveSource
{
    public function between(array $employeeIds, string $from, string $to): array
    {
        return [];
    }
}
