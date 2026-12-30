<?php

namespace App\Modules\Leave\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Services\LeaveAccess;
use App\Modules\Leave\Services\LeaveDayCalculator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Creates or edits a DRAFT leave request. */
class SaveLeaveRequest
{
    public const DISK = 'local';

    public function __construct(private readonly LeaveAccess $access, private readonly LeaveDayCalculator $calculator, private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $input */
    public function execute(User $actor, array $input, ?LeaveRequest $existing = null, ?UploadedFile $document = null): LeaveRequest
    {
        $v = Validator::make(array_map(fn ($x) => $x === '' ? null : $x, $input) + ['document' => $document], [
            'employee_id' => ['required', 'integer'],
            'leave_type_id' => ['required', 'integer'],
            'from_date' => ['required', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'half' => ['nullable', Rule::in(array_keys(LeaveRequest::HALVES))],
            'reason' => ['required', 'string', 'max:500'],
            'document' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ])->validate();

        $employee = Employee::query()->findOrFail($v['employee_id']);
        $this->access->ensureFor($actor, 'leave.requests.create', $employee);
        if ($existing) {
            $this->access->ensureFor($actor, 'leave.requests.create', $existing->employee);
            if ($existing->status !== 'draft') {
                throw new DomainException('Only a draft request can be edited.');
            }
        }
        $type = LeaveType::query()->find($v['leave_type_id']);
        if (! $type || ! $type->is_active) {
            throw ValidationException::withMessages(['leave_type_id' => 'Select an active leave type.']);
        }
        $from = $v['from_date'];
        $to = $v['to_date'] ?? $from;
        if (strtotime($to) - strtotime($from) > 366 * 86400) {
            throw ValidationException::withMessages(['to_date' => 'A request can cover at most one year.']);
        }
        $policy = $type->policyOn($from);
        $half = $v['half'] ?? null;
        if ($half && ($from !== $to || ! $policy['allows_half_day'])) {
            throw ValidationException::withMessages(['half' => $from !== $to ? 'Half-day leave is for a single date.' : 'This leave type cannot be taken as a half day.']);
        }
        $days = $this->calculator->days($employee, $from, $to, $half, (bool) $policy['counts_off_days']);
        if ($days->isEmpty()) {
            throw ValidationException::withMessages(['from_date' => 'There is no working day in this period.']);
        }

        $request = $existing ?? new LeaveRequest(['requested_by' => $actor->id, 'status' => 'draft']);
        $request->fill(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'from_date' => $from, 'to_date' => $to, 'half' => $half,
            'days' => $days->sum(), 'reason' => $v['reason']]);
        if ($document) {
            $request->document_path = $document->store('leave-documents', self::DISK);
            $request->document_name = mb_substr($document->getClientOriginalName(), 0, 255);
        }
        $request->save();
        $this->audit->record('leave.request.saved', $request, null, ['type' => $type->name, 'from' => $from, 'to' => $to, 'days' => $days->sum()], $actor, $employee->label());

        return $request;
    }
}
