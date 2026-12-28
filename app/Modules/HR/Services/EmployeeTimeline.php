<?php

namespace App\Modules\HR\Services;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeEvent;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Writes and reads the business timeline of an employee. Reading hides what the viewer may not see. */
class EmployeeTimeline
{
    /** @param  array<string, mixed>  $details never amounts or statutory numbers */
    public function record(Employee $employee, string $type, string $summary, ?CarbonInterface $date = null, string $visibility = EmployeeEvent::GENERAL, array $details = [], ?User $actor = null): EmployeeEvent
    {
        return EmployeeEvent::query()->create([
            'employee_id' => $employee->id, 'event_type' => $type, 'visibility' => $visibility,
            'effective_date' => ($date ?? today())->toDateString(), 'summary' => $summary,
            'details' => $details ?: null, 'recorded_by' => $actor?->getKey(),
        ]);
    }

    /** @return Collection<int, EmployeeEvent> */
    public function for(Employee $employee, User $viewer, int $limit = 100): Collection
    {
        $allowed = [EmployeeEvent::GENERAL];
        if ($viewer->can('hr.epf.view')) {
            $allowed[] = EmployeeEvent::EPF;
        }
        if ($viewer->can('hr.compensation.view')) {
            $allowed[] = EmployeeEvent::COMPENSATION;
        }

        return $employee->events()->with('recorder:id,name')->whereIn('visibility', $allowed)
            ->orderByDesc('effective_date')->orderByDesc('id')->limit($limit)->get();
    }
}
