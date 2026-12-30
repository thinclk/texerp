<?php

namespace App\Modules\Attendance\Livewire;

use App\Modules\Attendance\Actions\VerifyAttendance;
use App\Modules\Attendance\Livewire\Concerns\AttendancePage;
use App\Modules\Attendance\Models\Record;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/** Records that are processed but not yet verified, for bulk verification. */
class Verification extends Component
{
    use AttendancePage, WithPagination;

    public string $from = '';

    public string $to = '';

    /** @var list<string> */
    public array $selected = [];

    public string $reason = '';

    public function mount(): void
    {
        $this->allow('attendance.verification.verify');
        $this->from = today()->startOfMonth()->subMonth()->toDateString();
        $this->to = today()->toDateString();
    }

    public function updated(string $property): void
    {
        in_array($property, ['from', 'to'], true) && $this->reset('selected') && $this->resetPage();
    }

    private function query()
    {
        return Record::query()->visibleTo(auth()->user())->where('review_status', '!=', 'verified')
            ->when($this->isDate($this->from), fn ($q) => $q->whereDate('date', '>=', $this->from))
            ->when($this->isDate($this->to), fn ($q) => $q->whereDate('date', '<=', $this->to));
    }

    public function selectReady(): void
    {
        $this->allow('attendance.verification.verify');
        $this->selected = $this->query()->where('processing_status', 'processed')->where('classification', '!=', 'pending')
            ->whereDoesntHave('exceptions', fn ($q) => $q->where('severity', 'critical')->whereIn('status', ['open', 'under_review']))
            ->limit(2000)->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    public function verify(VerifyAttendance $action): void
    {
        [$ok, $result] = $this->run(fn () => $action->execute(auth()->user(), $this->selected, $this->reason));
        if ($ok) {
            $this->toast($result['blocked'] ? 'warning' : 'success', "{$result['verified']} verified.".($result['blocked'] ? ' Not verified (pending or critical exceptions): '.implode(', ', array_slice($result['blocked'], 0, 10)) : ''));
            $this->reset('selected', 'reason');
        }
    }

    public function render(): View
    {
        $this->allow('attendance.verification.verify');

        return view('modules.attendance.verification', [
            'page' => $this->query()->with('employee:id,display_name,employee_code')->orderBy('date')->orderBy('employee_id')->paginate(25),
            'canOverride' => auth()->user()->can('attendance.verification.override'),
        ]);
    }
}
