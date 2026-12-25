<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\CalendarAssignment;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\Organisation\Services\AccessScope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Assigns a working calendar to a division, department or employee from a date. Same rules as shift assignments. */
class AssignCalendar
{
    private const TABLES = ['division' => 'business_divisions', 'department' => 'departments', 'employee' => 'hr_employees'];

    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access, private readonly AccessScope $scope) {}

    public function execute(User $actor, array $input): CalendarAssignment
    {
        $this->access->ensure($actor, 'hr.working-calendars.assign');
        $input = array_map(fn ($v) => is_string($v) && trim($v) === '' ? null : $v, $input);
        $type = (string) ($input['scope_type'] ?? '');
        $data = Validator::make($input, [
            'working_calendar_id' => ['required', 'integer', Rule::exists('hr_working_calendars', 'id')->where('is_active', true)],
            'scope_type' => ['required', Rule::in(array_keys(self::TABLES))],
            'target_id' => ['required', 'integer', Rule::exists(self::TABLES[$type] ?? 'departments', 'id')],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ], [], ['working_calendar_id' => 'working calendar', 'target_id' => 'division, department or employee'])->validate();

        $target = (int) $data['target_id'];
        $allowed = match ($type) {
            'division' => $this->scope->allowsDivision($actor, $target),
            'department' => $this->scope->allowsDepartment($actor, $target),
            default => $this->access->inScope($actor, Employee::query()->findOrFail($target)),
        };
        if (! $allowed) {
            throw new AuthorizationException('That is outside your access scope.');
        }
        $from = CarbonImmutable::parse($data['effective_from']);
        $to = $data['effective_to'] ?? null;

        return DB::transaction(function () use ($actor, $data, $type, $target, $from, $to) {
            $existing = CalendarAssignment::query()->where('scope_type', $type)->where("{$type}_id", $target)->lockForUpdate()->get();
            if ($existing->isNotEmpty() && $from->isBefore(today())) {
                throw ValidationException::withMessages(['effective_from' => 'There is already a calendar history here; a change cannot start in the past.']);
            }
            foreach ($existing as $old) {
                $overlaps = ($old->effective_to === null || $old->effective_to->toDateString() >= $from->toDateString())
                    && ($to === null || $old->effective_from->toDateString() <= $to);
                if (! $overlaps) {
                    continue;
                }
                if ($old->effective_to !== null || $old->effective_from->toDateString() >= $from->toDateString()) {
                    throw ValidationException::withMessages(['effective_from' => 'A calendar is already assigned in that period.']);
                }
                $old->update(['effective_to' => $from->subDay()->toDateString()]);
            }
            $assignment = CalendarAssignment::query()->create([
                'working_calendar_id' => $data['working_calendar_id'], 'scope_type' => $type, "{$type}_id" => $target,
                'effective_from' => $from->toDateString(), 'effective_to' => $to, 'created_by' => $actor->id,
            ]);
            $calendar = $assignment->calendar;
            $this->audit->record('hr.working_calendar.assigned', $calendar, null,
                ['to' => $assignment->targetLabel(), 'from' => $from->toDateString(), 'until' => $to], $actor, $calendar->label());

            return $assignment;
        });
    }

    /** Ends a running calendar assignment today, or removes one that has not started. */
    public function end(User $actor, CalendarAssignment $assignment): void
    {
        $this->access->ensure($actor, 'hr.working-calendars.assign');
        $allowed = match ($assignment->scope_type) {
            'division' => $this->scope->allowsDivision($actor, (int) $assignment->division_id),
            'department' => $this->scope->allowsDepartment($actor, (int) $assignment->department_id),
            default => $this->access->inScope($actor, $assignment->employee),
        };
        if (! $allowed) {
            throw new AuthorizationException('That is outside your access scope.');
        }
        DB::transaction(function () use ($actor, $assignment) {
            $calendar = $assignment->calendar;
            $values = ['to' => $assignment->targetLabel(), 'from' => $assignment->effective_from->toDateString()];
            if ($assignment->effective_from->isAfter(today())) {
                $assignment->delete();
            } elseif ($assignment->effective_to === null || $assignment->effective_to->isAfter(today())) {
                $assignment->update(['effective_to' => today()->toDateString()]);
            } else {
                return;
            }
            $this->audit->record('hr.working_calendar.assignment_ended', $calendar, $values, null, $actor, $calendar->label());
        });
    }
}
