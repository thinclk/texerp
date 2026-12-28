<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** Refuses a schedule in which two shifts of one person overlap (typically a night shift running into the next morning). */
class RosterCollisions
{
    public function __construct(private readonly ScheduleResolver $resolver) {}

    public function ensure(Employee $employee, string $date): void
    {
        $day = CarbonImmutable::parse($date);
        $all = $this->resolver->resolveRange(collect([$employee]), $day->subDay()->toDateString(), $day->addDay()->toDateString())[$employee->id];
        $list = array_values($all);
        foreach ([[0, 1], [1, 2]] as [$a, $b]) {
            $first = $list[$a];
            $second = $list[$b];
            if ($first->isScheduled() && $second->isScheduled() && $first->endsAt->greaterThan($second->startsAt)) {
                throw ValidationException::withMessages(['shift_type_id' => sprintf('%s: the %s shift of %s runs until %s and overlaps the %s shift of %s.',
                    $employee->display_name, $first->shiftName, CarbonImmutable::parse($first->date)->format('j M'), $first->endsAt->format('j M H:i'),
                    $second->shiftName, CarbonImmutable::parse($second->date)->format('j M'))]);
            }
        }
    }
}
