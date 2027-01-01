<?php

namespace App\Modules\Attendance\Support;

/** Approved leave as Attendance needs to see it. The Leave module provides the implementation. */
interface LeaveSource
{
    /**
     * @param  list<int>  $employeeIds
     * @return array<int, array<string, list<array{portion: float, half: ?string, paid: float, type: string}>>>
     *                                                                                                          employee id => date => leave parts; paid is the paid share 0..1
     */
    public function between(array $employeeIds, string $from, string $to): array;
}
