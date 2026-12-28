<?php

namespace App\Modules\HR\Livewire\Employees;

use App\Modules\HR\Actions\SaveBackgroundEntry;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\BackgroundEntry;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\EmployeeTimeline;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** History tab: consolidated timeline (sensitive entries filtered by the viewer's permissions), code history, assignments and optional background records. */
class HistoryPanel extends Component
{
    use HandlesActions;

    #[Locked]
    public int $employeeId;

    public bool $showForm = false;

    #[Locked]
    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(int $employeeId): void
    {
        $this->employeeId = $employeeId;
        $this->employee();
    }

    private function employee(): Employee
    {
        $employee = Employee::query()->findOrFail($this->employeeId);
        app(EmployeeAccess::class)->ensure(auth()->user(), 'hr.history.view', $employee);

        return $employee;
    }

    public function openForm(?int $id = null): void
    {
        $entry = $id ? $this->employee()->background()->findOrFail($id) : null;
        $this->editingId = $entry?->id;
        $this->form = [
            'kind' => $entry->kind ?? 'previous_employment', 'title' => $entry->title ?? '', 'organisation' => $entry->organisation ?? '',
            'from_date' => $entry?->from_date?->format('Y-m-d') ?? '', 'to_date' => $entry?->to_date?->format('Y-m-d') ?? '', 'details' => $entry->details ?? '',
        ];
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->reset('showForm', 'form', 'editingId');
    }

    public function save(SaveBackgroundEntry $action): void
    {
        $employee = $this->employee();
        $entry = $this->editingId ? $employee->background()->findOrFail($this->editingId) : null;
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $employee, $this->form, $entry), 'form', 'Saved.');
        $ok && $this->closeForm();
    }

    public function delete(int $id, SaveBackgroundEntry $action): void
    {
        $employee = $this->employee();
        $this->run(fn () => $action->delete(auth()->user(), $employee, $employee->background()->findOrFail($id)), '', 'Removed.');
    }

    public function render(): View
    {
        $employee = $this->employee();
        $user = auth()->user();
        $access = app(EmployeeAccess::class);

        return view('modules.hr.employees.history', [
            'events' => app(EmployeeTimeline::class)->for($employee, $user),
            'codes' => $employee->codes()->orderByDesc('id')->get(),
            'background' => $employee->background()->orderByDesc('from_date')->orderByDesc('id')->get()->groupBy('kind'),
            'kinds' => BackgroundEntry::KINDS,
            'transfers' => $access->can($user, 'hr.transfers.view', $employee) ? $employee->transfers()->with(['toDivision', 'toDepartment', 'toSection', 'toDesignation', 'toLocation', 'toManager'])->orderByDesc('effective_date')->limit(20)->get() : collect(),
            'assignments' => $access->can($user, 'hr.assignments.view', $employee) ? $employee->temporaryAssignments()->with(['division', 'department', 'section'])->orderByDesc('starts_at')->limit(20)->get() : collect(),
            'canEdit' => $user->can('hr.history.update'),
        ]);
    }
}
