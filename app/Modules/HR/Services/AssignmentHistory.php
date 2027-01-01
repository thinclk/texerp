<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeTransfer;
use Illuminate\Support\Collection;

/** The home assignment of an employee as it was on a date, reconstructed from transfers applied afterwards. */
class AssignmentHistory
{
    /**
     * @param  list<int>  $employeeIds
     * @return Collection<int, Collection<int, EmployeeTransfer>> applied transfers per employee, oldest first
     */
    public function transfers(array $employeeIds): Collection
    {
        return EmployeeTransfer::query()->where('status', 'applied')->whereIn('employee_id', $employeeIds)
            ->orderBy('effective_date')->orderBy('id')->get()->groupBy('employee_id');
    }

    /** @return array{location_id: ?int, division_id: ?int, department_id: ?int} */
    public function homeOn(Employee $employee, string $date, ?Collection $transfers): array
    {
        $next = $transfers?->first(fn ($t) => $t->effective_date->toDateString() > $date);

        return [
            'location_id' => $next ? $next->from_location_id : $employee->location_id,
            'division_id' => $next?->from_division_id ?? $employee->division_id,
            'department_id' => $next?->from_department_id ?? $employee->department_id,
        ];
    }
}
