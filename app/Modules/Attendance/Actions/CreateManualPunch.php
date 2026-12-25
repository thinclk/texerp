<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\Punch;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** A check-in typed in by a person: marked as manual, attributed to them, and never replacing a device record. */
class CreateManualPunch
{
    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access) {}

    public function execute(User $actor, array $input): Punch
    {
        $this->access->ensure($actor, 'attendance.checkins.manual');
        $v = Validator::make($input, [
            'employee_id' => ['required', 'integer'],
            'occurred_at' => ['required', 'date', 'before_or_equal:now'],
            'punch_type' => ['required', Rule::in(['in', 'out', 'break_in', 'break_out'])],
            'reason' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['employee_id' => 'employee', 'occurred_at' => 'date and time'])->validate();

        $employee = Employee::query()->findOrFail($v['employee_id']);
        $this->access->ensure($actor, 'attendance.checkins.manual', $employee);
        $at = CarbonImmutable::parse($v['occurred_at']);
        if ($at->toDateString() < $employee->date_of_joining->toDateString()
            || ($employee->last_working_date && $at->toDateString() > $employee->last_working_date->copy()->addDay()->toDateString())) {
            throw ValidationException::withMessages(['occurred_at' => 'That date is outside the employment period.']);
        }

        try {
            $punch = Punch::query()->create([
                'source_type' => 'manual', 'employee_id' => $employee->id, 'original_timestamp' => $v['occurred_at'], 'original_punch_type' => $v['punch_type'],
                'occurred_at' => $at, 'timezone' => config('app.timezone'), 'punch_type' => $v['punch_type'], 'received_at' => now(), 'status' => 'matched',
                'fingerprint' => hash('sha256', json_encode(['manual', $employee->id, $at->format('Y-m-d H:i:s'), $v['punch_type']])),
                'reason' => $v['reason'], 'notes' => $v['notes'] ?? null, 'created_by' => $actor->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['occurred_at' => 'The same manual check-in already exists. If it was excluded, restore it instead.']);
        }
        $this->audit->record('attendance.checkin.manual_created', $punch, null, ['employee' => $employee->employee_code, 'at' => $at->format('Y-m-d H:i'), 'type' => $v['punch_type'], 'reason' => $v['reason']], $actor, $employee->label());

        return $punch;
    }
}
