<?php

namespace App\Modules\HR\Livewire\Scheduling;

use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\HR\Actions\AssignShift;
use App\Modules\HR\Actions\EndShiftAssignment;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\ShiftAssignment;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Models\WorkingCalendar;
use App\Modules\HR\Support\PickLists;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Default shift assignments: history, and assigning one or many employees. */
class ShiftAssignments extends Component
{
    use HandlesActions, HasFilterBuilder, WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public int $perPage = 15;

    public bool $creating = false;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var list<string> */
    public array $picked = [];

    public string $pickSearch = '';

    public string $pickDepartment = '';

    public bool $pickUnassigned = false;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('hr.shift-assignments.view'), 403);
    }

    public function updating(string $property): void
    {
        $property === 'search' && $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array($this->perPage, [10, 15, 25, 50, 100], true) ? $this->perPage : 15;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
    }

    public function openNew(): void
    {
        abort_unless(auth()->user()->can('hr.shift-assignments.create'), 403);
        $this->resetErrorBag();
        $this->reset('picked', 'pickSearch', 'pickDepartment', 'pickUnassigned');
        $this->form = ['shift_type_id' => '', 'working_calendar_id' => '', 'effective_from' => today()->toDateString(), 'effective_to' => '', 'notes' => ''];
        $this->creating = true;
    }

    public function closeModal(): void
    {
        $this->reset('creating', 'form', 'picked');
        $this->resetErrorBag();
    }

    public function pickAll(): void
    {
        $this->picked = array_values(array_unique([...$this->picked, ...$this->candidates()->pluck('hr_employees.id')->map(fn ($id) => (string) $id)->all()]));
    }

    public function save(AssignShift $action): void
    {
        [$ok, $count] = $this->run(fn () => $action->execute(auth()->user(), $this->picked, $this->form), 'form');
        if ($ok) {
            $this->toast('success', "Shift assigned to {$count} employee(s).");
            $this->closeModal();
        }
    }

    public function end(int $id, EndShiftAssignment $action): void
    {
        $assignment = ShiftAssignment::query()->whereIn('employee_id', $this->visibleIds())->findOrFail($id);
        $this->run(fn () => $action->execute(auth()->user(), $assignment), '', 'Assignment updated.');
    }

    private function visibleIds(): Builder
    {
        return Employee::query()->visibleTo(auth()->user())->select('hr_employees.id');
    }

    /** Employees that can be picked: visible, still employed, narrowed by the dialog's filters. */
    private function candidates(): Builder
    {
        $today = today()->toDateString();

        return Employee::query()->visibleTo(auth()->user())
            ->whereNotIn('status', [EmploymentStatus::Resigned->value, EmploymentStatus::Terminated->value, EmploymentStatus::Retired->value])
            ->when(trim($this->pickSearch) !== '', fn ($q) => $q->search($this->pickSearch))
            ->when($this->pickDepartment !== '', fn ($q) => $q->where('hr_employees.department_id', (int) $this->pickDepartment))
            ->when($this->pickUnassigned, fn ($q) => $q->whereNotIn('hr_employees.id', ShiftAssignment::query()->overlapping($today)->select('employee_id')))
            ->orderBy('display_name')->limit(500);
    }

    protected function filterFields(): array
    {
        return [
            'phase' => ['label' => 'Phase', 'type' => 'select', 'options' => ['current' => 'Current', 'upcoming' => 'Upcoming', 'ended' => 'Ended', 'cancelled' => 'Cancelled'], 'apply' => function ($q, string $v) {
                $today = today()->toDateString();
                match ($v) {
                    'cancelled' => $q->where('status', 'cancelled'),
                    'upcoming' => $q->where('status', 'active')->whereDate('effective_from', '>', $today),
                    'current' => $q->where('status', 'active')->whereDate('effective_from', '<=', $today)->where(fn ($w) => $w->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today)),
                    default => $q->where('status', 'active')->whereDate('effective_to', '<', $today),
                };
            }],
            'shift' => ['label' => 'Shift', 'type' => 'select', 'column' => 'shift_type_id', 'options' => ShiftType::query()->orderBy('name')->pluck('name', 'id')->all()],
            'from' => ['label' => 'Effective from', 'type' => 'date', 'column' => 'effective_from'],
        ];
    }

    public function render(): View
    {
        $user = auth()->user();
        $query = ShiftAssignment::query()->with(['employee:id,display_name,employee_code', 'shiftType:id,name', 'calendar:id,name'])
            ->whereIn('employee_id', $this->visibleIds())
            ->when(trim($this->search) !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->search($this->search)->select('hr_employees.id')))
            ->tap(fn ($q) => $this->applyFilterBuilder($q))
            ->orderByDesc('effective_from')->orderByDesc('id');

        return view('modules.hr.scheduling.assignments', [
            'page' => $query->paginate($this->perPage),
            'builder' => $this->filterBuilderData(),
            'canCreate' => $user->can('hr.shift-assignments.create'),
            'canEnd' => $user->can('hr.shift-assignments.update'),
            'canBulk' => $user->can('hr.shift-assignments.bulk'),
            'candidates' => $this->creating ? $this->candidates()->get(['hr_employees.id', 'display_name', 'employee_code']) : collect(),
            'shifts' => $this->creating ? ShiftType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all() : [],
            'calendars' => $this->creating ? WorkingCalendar::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all() : [],
            'departments' => $this->creating ? PickLists::departments($user) : [],
        ])->title('Shift Assignments');
    }
}
