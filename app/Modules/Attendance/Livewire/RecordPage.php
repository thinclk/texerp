<?php

namespace App\Modules\Attendance\Livewire;

use App\Modules\Attendance\Actions\ProcessAttendance;
use App\Modules\Attendance\Actions\ReopenAttendance;
use App\Modules\Attendance\Actions\VerifyAttendance;
use App\Modules\Attendance\Livewire\Concerns\AttendancePage;
use App\Modules\Attendance\Models\Correction;
use App\Modules\Attendance\Models\Punch;
use App\Modules\Attendance\Models\Record;
use App\Modules\Core\Models\AuditLog;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One employee-day: results, raw punches, exceptions, corrections and revision history. Figures are never edited here. */
class RecordPage extends Component
{
    use AttendancePage;

    #[Locked]
    public int $recordId;

    public string $tab = 'details';

    public bool $reopening = false;

    public bool $overriding = false;

    public string $reason = '';

    public int $activityLimit = 10;

    public function mount(int $record): void
    {
        $this->recordId = $record;
        $this->record();
    }

    private function record(): Record
    {
        $this->allow('attendance.records.view');

        return Record::query()->visibleTo(auth()->user())->with(['employee', 'division', 'workDivision', 'department', 'workDepartment', 'verifier'])->findOrFail($this->recordId);
    }

    public function closeModal(): void
    {
        $this->reset('reopening', 'overriding', 'reason');
        $this->resetErrorBag();
    }

    public function showMoreActivity(): void
    {
        $this->activityLimit = min($this->activityLimit + 10, 100);
    }

    public function verify(VerifyAttendance $action): void
    {
        if ($this->overriding && trim($this->reason) === '') {
            $this->addError('reason', 'Give a reason for the override.');

            return;
        }
        [$ok, $result] = $this->run(fn () => $action->execute(auth()->user(), [$this->record()->id], $this->overriding ? $this->reason : null));
        if (! $ok) {
            return;
        }
        if ($result['blocked']) {
            auth()->user()->can('attendance.verification.override')
                ? $this->overriding = true
                : $this->toast('warning', 'This record is pending or has critical exceptions and cannot be verified.');

            return;
        }
        $this->closeModal();
        $this->toast('success', 'Verified.');
    }

    public function reopen(ReopenAttendance $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->record(), $this->reason), '', 'Reopened.');
        $ok && $this->closeModal();
    }

    public function reprocess(ProcessAttendance $action): void
    {
        $r = $this->record();
        [$ok, $result] = $this->run(fn () => $action->execute(auth()->user(), ['from' => $r->date->toDateString(), 'to' => $r->date->toDateString(), 'employee_ids' => [$r->employee_id]]));
        if ($ok) {
            $this->toast('success', $result['counts']['locked'] ? 'Verified records are locked.' : ($result['counts']['updated'] ? 'Reprocessed: the record changed.' : 'Reprocessed: nothing changed.'));
        }
    }

    public function render(): View
    {
        $record = $this->record();
        $user = auth()->user();
        $date = $record->date->toDateString();
        $visible = fn () => Record::query()->visibleTo($user)->where('employee_id', $record->employee_id);

        $punches = collect();
        if ($user->can('attendance.checkins.view')) {
            $used = array_column($record->snapshot['punches'] ?? [], 'id');
            $punches = Punch::query()->with(['device:id,name', 'creator:id,name'])->where('employee_id', $record->employee_id)
                ->where(fn ($q) => $q->whereIn('id', $used)->orWhereBetween('occurred_at', [$record->date->copy()->startOfDay(), $record->date->copy()->addDay()->endOfDay()]))
                ->orderBy('occurred_at')->get();
        }

        $activity = null;
        $hasMore = false;
        if ($user->can('core.audit.view') && $user->can('attendance.records.history')) {
            $entries = AuditLog::query()->with('user:id,name,username')->where('entity_type', 'Record')->where('entity_id', $record->id)
                ->where('event', 'like', 'attendance.%')->latest('id')->limit($this->activityLimit + 1)->get();
            $hasMore = $entries->count() > $this->activityLimit;
            $activity = $entries->take($this->activityLimit);
        }

        return view('modules.attendance.record', [
            'record' => $record,
            'punches' => $punches,
            'used' => array_flip(array_column($record->snapshot['punches'] ?? [], 'id')),
            'exceptions' => $user->can('attendance.exceptions.view') ? $record->exceptions()->with('reviewer:id,name')->orderBy('id')->get() : collect(),
            'corrections' => $user->can('attendance.corrections.view') ? Correction::query()->with(['requester:id,name', 'reviewer:id,name'])->where('employee_id', $record->employee_id)->whereDate('date', $date)->orderByDesc('id')->get() : collect(),
            'revisions' => $user->can('attendance.records.history') ? $record->revisions()->with('creator:id,name')->limit(50)->get() : collect(),
            // List order is newest first: "previous" is the newer day of the same employee.
            'previous' => $visible()->whereDate('date', '>', $date)->orderBy('date')->first(['id']),
            'next' => $visible()->whereDate('date', '<', $date)->orderByDesc('date')->first(['id']),
            'activity' => $activity,
            'hasMoreActivity' => $hasMore,
            'canVerify' => $user->can('attendance.verification.verify'),
            'canUnlock' => $user->can('attendance.verification.unlock'),
            'canProcess' => $user->can('attendance.records.process'),
            'canCorrect' => $user->can('attendance.corrections.create'),
            'canHistory' => $user->can('attendance.records.history'),
        ])->title('Attendance');
    }
}
