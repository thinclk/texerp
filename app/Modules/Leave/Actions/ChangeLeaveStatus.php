<?php

namespace App\Modules\Leave\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\Record;
use App\Modules\Attendance\Services\AttendanceProcessingService;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveTransaction;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Services\LeaveAccess;
use App\Modules\Leave\Services\LeaveBalances;
use App\Modules\Leave\Services\LeaveDayCalculator;
use App\Modules\Leave\Services\LeaveSettings;
use App\Support\PeriodLocks;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Draft -> Submitted -> Approved / Rejected, plus withdrawal and cancellation of approved leave. The employee row is
 * locked, so two approvals cannot spend the same balance. Verified attendance and finalised payroll are never
 * changed from here: they must be reopened or adjusted through their own controls first.
 */
class ChangeLeaveStatus
{
    public function __construct(
        private readonly LeaveAccess $access,
        private readonly EmployeeAccess $employees,
        private readonly LeaveBalances $balances,
        private readonly LeaveSettings $settings,
        private readonly LeaveDayCalculator $calculator,
        private readonly PeriodLocks $locks,
        private readonly AttendanceProcessingService $attendance,
        private readonly AuditLogger $audit,
    ) {}

    public function submit(User $actor, LeaveRequest $request): LeaveRequest
    {
        return $this->locked($request, function (LeaveRequest $r, Employee $employee) use ($actor) {
            $this->access->ensureFor($actor, 'leave.requests.submit', $employee);
            $this->expect($r, 'draft');
            $this->check($r, $employee);
            $r->fill(['status' => 'submitted', 'submitted_at' => now()])->save();
            $this->log('submitted', $r, $employee, $actor);
        });
    }

    public function approve(User $actor, LeaveRequest $request, ?string $note = null): LeaveRequest
    {
        $approved = $this->locked($request, function (LeaveRequest $r, Employee $employee) use ($actor, $note) {
            $this->employees->ensure($actor, 'leave.requests.approve', $employee);
            $this->expect($r, 'submitted');
            $this->ensureNotOwn($actor, $r, $employee);
            $policy = $this->check($r, $employee);
            $share = LeaveType::paidShare($policy);
            if ($share === null) {
                throw new DomainException('The pay treatment of this leave type is not decided yet. Set it before approving.');
            }
            foreach ($this->calculator->days($employee, $r->from_date->toDateString(), $r->to_date->toDateString(), $r->half, (bool) $policy['counts_off_days']) as $date => $portion) {
                $r->leaveDays()->create(['employee_id' => $employee->id, 'date' => $date, 'portion' => $portion, 'half' => $r->half, 'paid_share' => $share]);
            }
            $r->days = $r->leaveDays()->sum('portion');
            $r->fill(['status' => 'approved', 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $note ?: null])->save();
            $this->ledger($r, 'consumption', -$r->days, $actor);
            $this->log('approved', $r, $employee, $actor);
        });
        $this->reprocess($approved, $actor);

        return $approved;
    }

    public function reject(User $actor, LeaveRequest $request, string $reason): LeaveRequest
    {
        return $this->locked($request, function (LeaveRequest $r, Employee $employee) use ($actor, $reason) {
            $this->employees->ensure($actor, 'leave.requests.approve', $employee);
            $this->expect($r, 'submitted');
            $this->ensureNotOwn($actor, $r, $employee);
            $this->reason($reason, 'review_note');
            $r->fill(['status' => 'rejected', 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => mb_substr($reason, 0, 500)])->save();
            $this->log('rejected', $r, $employee, $actor);
        });
    }

    public function withdraw(User $actor, LeaveRequest $request): LeaveRequest
    {
        return $this->locked($request, function (LeaveRequest $r, Employee $employee) use ($actor) {
            $this->access->ensureFor($actor, 'leave.requests.submit', $employee);
            if (! in_array($r->status, ['draft', 'submitted'], true)) {
                throw new DomainException('Only a draft or submitted request can be withdrawn.');
            }
            $r->fill(['status' => 'withdrawn', 'cancelled_by' => $actor->id, 'cancelled_at' => now()])->save();
            $this->log('withdrawn', $r, $employee, $actor);
        });
    }

    public function cancel(User $actor, LeaveRequest $request, string $reason): LeaveRequest
    {
        $cancelled = $this->locked($request, function (LeaveRequest $r, Employee $employee) use ($actor, $reason) {
            $this->employees->ensure($actor, 'leave.requests.cancel', $employee);
            $this->expect($r, 'approved');
            $this->reason($reason, 'cancel_reason');
            $this->ensureOpen($r, $employee);
            $this->ledger($r, 'restoration', $r->days, $actor);
            $r->leaveDays()->delete();
            $r->fill(['status' => 'cancelled', 'cancelled_by' => $actor->id, 'cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 500)])->save();
            $this->log('cancelled', $r, $employee, $actor);
        });
        $this->reprocess($cancelled, $actor);

        return $cancelled;
    }

    private function locked(LeaveRequest $request, Closure $change): LeaveRequest
    {
        return DB::transaction(function () use ($request, $change) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($request->employee_id);
            $r = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);
            $change($r, $employee);

            return $r;
        });
    }

    private function expect(LeaveRequest $r, string $status): void
    {
        if ($r->status !== $status) {
            throw new DomainException('This request is '.strtolower(LeaveRequest::STATUSES[$r->status]).'.');
        }
    }

    private function reason(string $reason, string $field): void
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages([$field => 'Give a reason.']);
        }
    }

    private function ensureNotOwn(User $actor, LeaveRequest $r, Employee $employee): void
    {
        if (! $this->settings->allowsSelfApproval() && ($r->requested_by === $actor->id || $employee->user_id === $actor->id)) {
            throw new AuthorizationException('You cannot decide your own leave request.');
        }
    }

    private function ensureOpen(LeaveRequest $r, Employee $employee): void
    {
        $from = $r->from_date->toDateString();
        $to = $r->to_date->toDateString();
        $this->locks->ensureOpen($employee->id, $from, $to);
        if (Record::query()->where('employee_id', $employee->id)->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->where('review_status', 'verified')->exists()) {
            throw new DomainException('Attendance in this period is verified. Reopen it first.');
        }
    }

    /** @return array<string, mixed> the policy that applies */
    private function check(LeaveRequest $r, Employee $employee): array
    {
        $type = $r->type;
        $from = $r->from_date->toDateString();
        $policy = $type->policyOn($from);
        $fail = fn (string $message) => throw ValidationException::withMessages(['leave_type_id' => $message]);

        if (($policy['employment_category'] ?? null) && $employee->employment_category->value !== $policy['employment_category']) {
            $fail('The employee\'s employment category is not eligible for this leave.');
        }
        if (($policy['employment_type_id'] ?? null) && (int) $employee->employment_type_id !== (int) $policy['employment_type_id']) {
            $fail('The employee\'s employment type is not eligible for this leave.');
        }
        if (($policy['min_service_months'] ?? null) && $employee->date_of_joining->copy()->addMonths((int) $policy['min_service_months'])->gt($r->from_date)) {
            $fail("This leave needs {$policy['min_service_months']} months of service.");
        }
        if ($policy['requires_document'] && ! $r->document_path) {
            $fail('A supporting document is required.');
        }
        if ($this->settings->yearOf($r->from_date) !== $this->settings->yearOf($r->to_date)) {
            throw ValidationException::withMessages(['to_date' => 'The period crosses two leave years; make one request for each.']);
        }
        $overlap = LeaveRequest::query()->where('employee_id', $employee->id)->where('id', '!=', $r->id)->whereIn('status', ['submitted', 'approved'])
            ->whereDate('from_date', '<=', $r->to_date)->whereDate('to_date', '>=', $r->from_date)->get()
            // Two different halves of one day do not clash.
            ->first(fn (LeaveRequest $o) => ! ($r->half && $o->half && $r->half !== $o->half));
        if ($overlap) {
            throw ValidationException::withMessages(['from_date' => 'It overlaps another leave request ('.$overlap->period().').']);
        }
        if ($policy['requires_balance'] && ! $policy['allow_negative']) {
            $year = $this->settings->yearOf($r->from_date);
            $available = $this->balances->balance($employee->id, $type->id, $year) - $this->balances->pending($employee->id, $type->id, $year, $r->id);
            if ($r->days > $available) {
                $fail("Not enough balance: {$r->days} day(s) requested, ".max(0, $available).' available.');
            }
        }
        $this->ensureOpen($r, $employee);

        return $policy;
    }

    private function ledger(LeaveRequest $r, string $type, float $days, User $actor): void
    {
        LeaveTransaction::query()->create([
            'employee_id' => $r->employee_id, 'leave_type_id' => $r->leave_type_id, 'leave_year' => $this->settings->yearOf($r->from_date),
            'entry_type' => $type, 'days' => $days, 'leave_request_id' => $r->id, 'effective_date' => $r->from_date,
            'dedupe_key' => "{$type}|{$r->id}", 'created_by' => $actor->id,
        ]);
    }

    private function log(string $event, LeaveRequest $r, Employee $employee, User $actor): void
    {
        $this->audit->record("leave.request.{$event}", $r, null, ['type' => $r->type->name, 'period' => $r->period(), 'days' => $r->days], $actor, $employee->label());
    }

    /** Attendance already processed (or past) days pick up the change at once. */
    private function reprocess(LeaveRequest $r, User $actor): void
    {
        $from = $r->from_date->toDateString();
        $to = min($r->to_date->toDateString(), today()->toDateString());
        if ($from <= $to) {
            $this->attendance->process(collect([$r->employee]), $from, $to, $actor->id);
        }
    }
}
