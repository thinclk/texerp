<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\Correction;
use App\Modules\Attendance\Models\Record;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Creates a draft correction request, keeping a copy of the attendance as it stood. Nothing changes until approval. */
class SaveCorrection
{
    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access) {}

    public function execute(User $actor, array $input): Correction
    {
        $this->access->ensure($actor, 'attendance.corrections.create');
        $input = array_map(fn ($x) => is_string($x) && trim($x) === '' ? null : $x, $input);
        $v = Validator::make($input, [
            'employee_id' => ['required', 'integer'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'type' => ['required', Rule::in(array_keys(Correction::TYPES))],
            'proposed_in' => ['nullable', 'date', 'before_or_equal:now'],
            'proposed_out' => ['nullable', 'date', 'before_or_equal:now'],
            'proposed_classification' => ['nullable', 'required_if:type,classification', Rule::in(Correction::CLASSIFICATIONS)],
            'reason' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['employee_id' => 'employee'])->validate();

        $employee = Employee::query()->findOrFail($v['employee_id']);
        $this->access->ensure($actor, 'attendance.corrections.create', $employee);
        $date = CarbonImmutable::parse($v['date']);
        $times = $v['type'] === 'times';
        $in = $times && ! empty($v['proposed_in']) ? CarbonImmutable::parse($v['proposed_in']) : null;
        $out = $times && ! empty($v['proposed_out']) ? CarbonImmutable::parse($v['proposed_out']) : null;

        if ($times && ! $in && ! $out) {
            throw ValidationException::withMessages(['proposed_in' => 'Give the IN time, the OUT time or both.']);
        }
        foreach (['proposed_in' => $in, 'proposed_out' => $out] as $field => $time) {
            // A shift may run past midnight, but a correction stays with the date the shift starts on.
            if ($time && ($time->lt($date->subHours(12)) || $time->gt($date->addHours(48)))) {
                throw ValidationException::withMessages([$field => 'The time is too far from the attendance date.']);
            }
        }
        if ($in && $out && $out->lte($in)) {
            throw ValidationException::withMessages(['proposed_out' => 'OUT must be after IN.']);
        }

        $record = Record::query()->where('employee_id', $employee->id)->whereDate('date', $date)->first();
        $correction = Correction::query()->create([
            'employee_id' => $employee->id, 'date' => $date->toDateString(), 'attendance_record_id' => $record?->id, 'type' => $v['type'],
            'proposed_in' => $in, 'proposed_out' => $out, 'proposed_classification' => $times ? null : $v['proposed_classification'],
            'reason' => $v['reason'], 'notes' => $v['notes'] ?? null, 'status' => 'draft', 'requested_by' => $actor->id,
            'original' => $record ? [
                'first_in' => $record->first_in?->format('Y-m-d H:i'), 'last_out' => $record->last_out?->format('Y-m-d H:i'),
                'classification' => $record->classification, 'worked_minutes' => $record->worked_minutes, 'revision' => $record->revision,
            ] : [],
        ]);
        $this->audit->record('attendance.correction.created', $correction, null, ['employee' => $employee->employee_code, 'date' => $date->toDateString(), 'reason' => $v['reason']], $actor, $employee->label());

        return $correction;
    }
}
