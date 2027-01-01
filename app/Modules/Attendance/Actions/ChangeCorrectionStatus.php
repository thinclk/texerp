<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\Correction;
use App\Modules\Attendance\Models\Record;
use App\Modules\Attendance\Services\AttendanceProcessingService;
use App\Modules\Attendance\Services\AttendanceSettings;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Services\EmployeeAccess;
use App\Support\PeriodLocks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * The correction workflow: draft -> submitted -> approved | rejected; draft or submitted -> cancelled.
 * Approval reprocesses the day, producing a new record revision. Self-approval is refused unless enabled, and
 * that applies to Super Administrators too.
 */
class ChangeCorrectionStatus
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EmployeeAccess $access,
        private readonly AttendanceSettings $settings,
        private readonly AttendanceProcessingService $service,
        private readonly PeriodLocks $locks,
    ) {}

    public function submit(User $actor, Correction $correction): void
    {
        $this->transition($actor, $correction, 'attendance.corrections.submit', ['draft'], fn (Correction $c) => $c->fill(['status' => 'submitted', 'submitted_at' => now()]));
    }

    public function cancel(User $actor, Correction $correction): void
    {
        $permission = (int) $correction->requested_by === (int) $actor->id ? 'attendance.corrections.create' : 'attendance.corrections.approve';
        $this->transition($actor, $correction, $permission, ['draft', 'submitted'], fn (Correction $c) => $c->fill(['status' => 'cancelled']));
    }

    public function reject(User $actor, Correction $correction, string $reason): void
    {
        $reason = trim($reason);
        Validator::make(['rejection_reason' => $reason], ['rejection_reason' => ['required', 'string', 'max:500']])->validate();
        $this->transition($actor, $correction, 'attendance.corrections.approve', ['submitted'],
            fn (Correction $c) => $c->fill(['status' => 'rejected', 'rejection_reason' => $reason, 'reviewed_by' => $actor->id, 'reviewed_at' => now()]));
    }

    public function approve(User $actor, Correction $correction): void
    {
        $this->transition($actor, $correction, 'attendance.corrections.approve', ['submitted'], function (Correction $c) use ($actor) {
            $own = (int) $c->requested_by === (int) $actor->id || (int) $c->employee->user_id === (int) $actor->id;
            if ($own && ! $this->settings->allowsSelfApproval()) {
                throw new DomainException('You cannot approve your own correction.');
            }
            $this->locks->ensureOpen($c->employee_id, $c->date->toDateString(), $c->date->toDateString());
            $record = Record::query()->where('employee_id', $c->employee_id)->whereDate('date', $c->date)->lockForUpdate()->first();
            if ($record?->isVerified()) {
                throw new DomainException('That attendance is verified. Reopen it before approving a correction.');
            }
            $c->fill(['status' => 'approved', 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
        });

        $correction->refresh();
        $date = $correction->date->toDateString();
        $this->service->process(collect([$correction->employee]), $date, $date, $actor->id);
    }

    private function transition(User $actor, Correction $correction, string $permission, array $from, callable $change): void
    {
        $this->access->ensure($actor, $permission, $correction->employee);

        DB::transaction(function () use ($actor, $correction, $from, $change) {
            $locked = Correction::query()->lockForUpdate()->findOrFail($correction->id);
            if (! in_array($locked->status, $from, true)) {
                throw new DomainException('This request is '.Correction::STATUSES[$locked->status].' and cannot be changed that way.');
            }
            $old = $locked->status;
            $change($locked);
            $locked->save();
            $this->audit->record('attendance.correction.'.$locked->status, $locked, ['status' => $old], ['status' => $locked->status], $actor, $locked->employee->label());
        });
        $correction->refresh();
    }
}
