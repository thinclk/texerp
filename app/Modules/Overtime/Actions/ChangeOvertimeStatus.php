<?php

namespace App\Modules\Overtime\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\Overtime\Models\OvertimeClaim;
use App\Modules\Overtime\Services\OvertimeRules;
use App\Support\PeriodLocks;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Detected -> Reviewed -> Submitted -> Approved, or Rejected / Cancelled. Detected, requested and approved
 * minutes are kept apart. Nothing is approved without a person, and nobody approves their own time.
 */
class ChangeOvertimeStatus
{
    public function __construct(
        private readonly EmployeeAccess $access,
        private readonly OvertimeRules $rules,
        private readonly PeriodLocks $locks,
        private readonly AuditLogger $audit,
    ) {}

    /** Also reopens a rejected, cancelled or changed-after-approval claim from the current attendance. */
    public function review(User $actor, OvertimeClaim $claim, int $minutes, ?string $reason = null): OvertimeClaim
    {
        return $this->change($actor, $claim, 'overtime.claims.review', function (OvertimeClaim $c) use ($minutes, $reason) {
            if (! in_array($c->status, ['detected', 'reviewed', 'rejected', 'cancelled'], true) && ! $c->needs_review) {
                throw new DomainException('This claim can no longer be changed.');
            }
            $record = $c->record()->with('employee:id,employment_type_id')->first();
            $detected = $this->rules->detected($record)[$c->category] ?? 0;
            if ($minutes < 1 || $minutes > 1440) {
                throw ValidationException::withMessages(['minutes' => 'Enter between 1 and 1440 minutes.']);
            }
            $max = $c->rule_snapshot['max_daily_minutes'] ?? null;
            if ($max !== null && $minutes > $max) {
                throw ValidationException::withMessages(['minutes' => "The rule allows at most {$max} minutes a day."]);
            }
            $expected = $c->rule_snapshot === null || ! $c->overtime_rule_id ? $detected : $c->requested_minutes;
            if ($minutes !== $detected && $minutes !== $expected && trim((string) $reason) === '') {
                throw ValidationException::withMessages(['reason' => 'Give a reason for adjusting the minutes.']);
            }
            $c->fill(['status' => 'reviewed', 'detected_minutes' => $detected, 'requested_minutes' => $minutes, 'approved_minutes' => null, 'approved_by' => null,
                'approved_at' => null, 'needs_review' => false, 'record_revision' => $record->revision, 'reason' => trim((string) $reason) ?: null]);

            return ['reviewed', $minutes, $c->reason];
        });
    }

    public function submit(User $actor, OvertimeClaim $claim): OvertimeClaim
    {
        return $this->change($actor, $claim, 'overtime.claims.submit', function (OvertimeClaim $c) use ($actor) {
            $this->expect($c, 'detected', 'reviewed');
            $this->ensureCurrent($c);
            $c->fill(['status' => 'submitted', 'submitted_by' => $actor->id]);

            return ['submitted', $c->requested_minutes, null];
        });
    }

    public function approve(User $actor, OvertimeClaim $claim, ?int $minutes = null, ?string $reason = null): OvertimeClaim
    {
        return $this->change($actor, $claim, 'overtime.claims.approve', function (OvertimeClaim $c, Employee $employee) use ($actor, $minutes, $reason) {
            $this->expect($c, 'submitted');
            $this->ensureCurrent($c);
            $this->ensureNotOwn($actor, $c, $employee);
            $minutes ??= $c->requested_minutes;
            if ($minutes < 1 || $minutes > $c->requested_minutes) {
                throw ValidationException::withMessages(['minutes' => 'Approve between 1 minute and the requested time.']);
            }
            if ($minutes < $c->requested_minutes && trim((string) $reason) === '') {
                throw ValidationException::withMessages(['reason' => 'Give a reason for approving less.']);
            }
            $c->fill(['status' => 'approved', 'approved_minutes' => $minutes, 'approved_by' => $actor->id, 'approved_at' => now()]);

            return ['approved', $minutes, $reason];
        });
    }

    public function reject(User $actor, OvertimeClaim $claim, string $reason): OvertimeClaim
    {
        return $this->change($actor, $claim, 'overtime.claims.approve', function (OvertimeClaim $c, Employee $employee) use ($actor, $reason) {
            $this->expect($c, 'submitted');
            $this->ensureNotOwn($actor, $c, $employee);
            $this->requireReason($reason);
            $c->fill(['status' => 'rejected', 'reason' => mb_substr($reason, 0, 500)]);

            return ['rejected', null, $reason];
        });
    }

    public function cancel(User $actor, OvertimeClaim $claim, string $reason): OvertimeClaim
    {
        return $this->change($actor, $claim, 'overtime.claims.cancel', function (OvertimeClaim $c) use ($reason) {
            $this->expect($c, 'detected', 'reviewed', 'submitted', 'approved');
            $this->requireReason($reason);
            $c->fill(['status' => 'cancelled', 'approved_minutes' => null, 'reason' => mb_substr($reason, 0, 500)]);

            return ['cancelled', null, $reason];
        });
    }

    /** @param  Closure(OvertimeClaim, Employee): array{0: string, 1: ?int, 2: ?string}  $change */
    private function change(User $actor, OvertimeClaim $claim, string $permission, Closure $change): OvertimeClaim
    {
        return DB::transaction(function () use ($actor, $claim, $permission, $change) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($claim->employee_id);
            $this->access->ensure($actor, $permission, $employee);
            $c = OvertimeClaim::query()->visibleTo($actor)->lockForUpdate()->find($claim->id) ?? throw new AuthorizationException('This claim is outside your access.');
            $date = $c->date->toDateString();
            $this->locks->ensureOpen($employee->id, $date, $date);
            [$event, $minutes, $note] = $change($c, $employee);
            $c->save();
            $c->events()->create(['event' => $event, 'minutes' => $minutes, 'note' => $note ? mb_substr($note, 0, 500) : null, 'user_id' => $actor->id]);
            $this->audit->record("overtime.claim.{$event}", $c, null, ['date' => $date, 'category' => $c->category, 'minutes' => $minutes], $actor, $employee->label());

            return $c;
        });
    }

    private function expect(OvertimeClaim $c, string ...$statuses): void
    {
        if (! in_array($c->status, $statuses, true)) {
            throw new DomainException('This claim is '.strtolower(OvertimeClaim::STATUSES[$c->status]).'.');
        }
    }

    private function ensureCurrent(OvertimeClaim $c): void
    {
        if ($c->needs_review) {
            throw new DomainException('Attendance changed after this claim was made. Review it again first.');
        }
    }

    private function ensureNotOwn(User $actor, OvertimeClaim $c, Employee $employee): void
    {
        if ($c->submitted_by === $actor->id || $employee->user_id === $actor->id) {
            throw new AuthorizationException('You cannot decide a claim you submitted or your own overtime.');
        }
    }

    private function requireReason(string $reason): void
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Give a reason.']);
        }
    }
}
