<?php

namespace App\Modules\HR\Livewire;

use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\HR\Actions\CancelTemporaryAssignment;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\TemporaryAssignment;
use App\Modules\HR\Support\PickLists;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Assignments extends Component
{
    use HandlesActions, HasFilterBuilder, WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public int $perPage = 15;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('hr.assignments.view'), 403);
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

    public function cancel(int $id, CancelTemporaryAssignment $action): void
    {
        $assignment = TemporaryAssignment::query()->whereIn('employee_id', Employee::query()->visibleTo(auth()->user())->select('hr_employees.id'))->findOrFail($id);
        $this->run(fn () => $action->execute(auth()->user(), $assignment), '', 'Assignment updated.');
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
    }

    protected function filterFields(): array
    {
        return [
            'phase' => ['label' => 'Phase', 'type' => 'select', 'options' => ['current' => 'Current', 'upcoming' => 'Upcoming', 'ended' => 'Ended', 'cancelled' => 'Cancelled'], 'apply' => function ($q, string $v) {
                $now = now();
                match ($v) {
                    'cancelled' => $q->where('status', 'cancelled'),
                    'upcoming' => $q->where('status', 'active')->where('starts_at', '>', $now),
                    'current' => $q->where('status', 'active')->where('starts_at', '<=', $now)->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', $now)),
                    default => $q->where('status', 'active')->where('ends_at', '<=', $now),
                };
            }],
            'division' => ['label' => 'Assigned division', 'type' => 'select', 'column' => 'division_id', 'options' => PickLists::divisions(auth()->user())],
            'starts' => ['label' => 'Start date', 'type' => 'date', 'column' => 'starts_at'],
            'ends' => ['label' => 'End date', 'type' => 'date', 'column' => 'ends_at'],
        ];
    }

    public function render(): View
    {
        $query = TemporaryAssignment::query()->with(['employee:id,display_name,employee_code', 'division', 'department', 'section', 'location'])
            ->whereIn('employee_id', Employee::query()->visibleTo(auth()->user())->select('hr_employees.id'))
            ->when(trim($this->search) !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->search($this->search)->select('hr_employees.id')))
            ->tap(fn ($q) => $this->applyFilterBuilder($q))
            ->orderByDesc('starts_at');

        return view('modules.hr.assignments', ['page' => $query->paginate($this->perPage), 'canCancel' => auth()->user()->can('hr.assignments.cancel'), 'builder' => $this->filterBuilderData()])->title('Temporary Assignments');
    }
}
