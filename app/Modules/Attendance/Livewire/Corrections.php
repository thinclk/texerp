<?php

namespace App\Modules\Attendance\Livewire;

use App\Modules\Attendance\Actions\ChangeCorrectionStatus;
use App\Modules\Attendance\Actions\SaveCorrection;
use App\Modules\Attendance\Livewire\Concerns\AttendancePage;
use App\Modules\Attendance\Models\Correction;
use App\Modules\Attendance\Models\Record;
use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Support\PickLists;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Corrections extends Component
{
    public bool $embedded = false;

    use AttendancePage, HasFilterBuilder, WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public int $perPage = 15;

    /** Pre-fills a new request when arriving from a daily record. */
    #[Url]
    public ?int $record = null;

    public bool $creating = false;

    /** @var array<string, mixed> */
    public array $form = [];

    #[Locked]
    public ?int $viewing = null;

    public string $rejection = '';

    public function mount(): void
    {
        $this->allow('attendance.corrections.view');
        if ($this->record && auth()->user()->can('attendance.corrections.create')) {
            $record = Record::query()->visibleTo(auth()->user())->find($this->record);
            $record && $this->openNew($record->employee_id, $record->date->toDateString());
        }
    }

    public function updating(string $property): void
    {
        $property === 'search' && $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = $this->cleanPerPage($this->perPage);
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
    }

    public function openNew(?int $employeeId = null, ?string $date = null): void
    {
        $this->allow('attendance.corrections.create');
        $this->form = ['employee_id' => (string) ($employeeId ?? ''), 'date' => $date ?? '', 'type' => 'times', 'proposed_in' => '', 'proposed_out' => '',
            'proposed_classification' => '', 'reason' => '', 'notes' => ''];
        $this->creating = true;
    }

    public function closeModal(): void
    {
        $this->reset('creating', 'form', 'viewing', 'rejection', 'record');
        $this->resetErrorBag();
    }

    public function save(SaveCorrection $action, ChangeCorrectionStatus $status, bool $submit = false): void
    {
        [$ok, $correction] = $this->run(fn () => $action->execute(auth()->user(), $this->form), 'form');
        if (! $ok) {
            return;
        }
        if ($submit) {
            $this->run(fn () => $status->submit(auth()->user(), $correction));
        }
        $this->closeModal();
        $this->toast('success', 'Correction saved as '.Correction::STATUSES[$correction->refresh()->status].'.');
    }

    private function find(int $id): Correction
    {
        $this->allow('attendance.corrections.view');

        return Correction::query()->visibleTo(auth()->user())->with(['employee', 'requester:id,name', 'reviewer:id,name'])->findOrFail($id);
    }

    public function view(int $id): void
    {
        $this->viewing = $this->find($id)->id;
        $this->reset('rejection');
        $this->resetErrorBag();
    }

    public function act(string $what, ChangeCorrectionStatus $action): void
    {
        $correction = $this->find((int) $this->viewing);
        [$ok] = $this->run(fn () => match ($what) {
            'submit' => $action->submit(auth()->user(), $correction),
            'approve' => $action->approve(auth()->user(), $correction),
            'reject' => $action->reject(auth()->user(), $correction, $this->rejection),
            'cancel' => $action->cancel(auth()->user(), $correction),
            default => null,
        }, '', 'Correction updated.');
        $ok && $this->closeModal();
    }

    protected function filterFields(): array
    {
        return [
            'status' => ['label' => 'Status', 'type' => 'select', 'column' => 'status', 'options' => Correction::STATUSES],
            'type' => ['label' => 'Type', 'type' => 'select', 'column' => 'type', 'options' => Correction::TYPES],
            'date' => ['label' => 'Attendance date', 'type' => 'date', 'column' => 'date'],
        ];
    }

    public function render(): View
    {
        $this->allow('attendance.corrections.view');
        $user = auth()->user();
        $term = trim($this->search);

        return view('modules.attendance.corrections', [
            'page' => Correction::query()->visibleTo($user)->with(['employee:id,display_name,employee_code', 'requester:id,name'])
                ->when($term !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->search($term)->select('hr_employees.id')))
                ->tap(fn ($q) => $this->applyFilterBuilder($q))->orderByDesc('id')->paginate($this->perPage),
            'builder' => $this->filterBuilderData(),
            'canCreate' => $user->can('attendance.corrections.create'),
            'canSubmit' => $user->can('attendance.corrections.submit'),
            'canApprove' => $user->can('attendance.corrections.approve'),
            'item' => $this->viewing ? $this->find($this->viewing) : null,
            'employees' => $this->creating ? PickLists::managers($user) : [],
            'breadcrumbs' => $this->breadcrumbs('Attendance Corrections'),
        ])->title('Attendance Corrections');
    }
}
