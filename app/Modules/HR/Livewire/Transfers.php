<?php

namespace App\Modules\HR\Livewire;

use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\HR\Actions\CancelTransfer;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeTransfer;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Transfers extends Component
{
    use HandlesActions, HasFilterBuilder, WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public int $perPage = 15;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('hr.transfers.view'), 403);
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

    public function cancel(int $id, CancelTransfer $action): void
    {
        $transfer = EmployeeTransfer::query()->whereIn('employee_id', Employee::query()->visibleTo(auth()->user())->select('hr_employees.id'))->findOrFail($id);
        $this->run(fn () => $action->execute(auth()->user(), $transfer), '', 'Transfer cancelled.');
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
    }

    protected function filterFields(): array
    {
        return [
            'status' => ['label' => 'Status', 'type' => 'select', 'column' => 'status', 'options' => ['pending' => 'Pending', 'applied' => 'Applied', 'cancelled' => 'Cancelled']],
            'effective' => ['label' => 'Effective date', 'type' => 'date', 'column' => 'effective_date'],
            'created' => ['label' => 'Recorded on', 'type' => 'date', 'column' => 'created_at'],
        ];
    }

    public function render(): View
    {
        $query = EmployeeTransfer::query()->with(['employee:id,display_name,employee_code', 'fromDivision', 'toDivision', 'fromDepartment', 'toDepartment', 'fromSection', 'toSection', 'fromDesignation', 'toDesignation', 'fromLocation', 'toLocation', 'fromManager:id,display_name', 'toManager:id,display_name'])
            ->whereIn('employee_id', Employee::query()->visibleTo(auth()->user())->select('hr_employees.id'))
            ->when(trim($this->search) !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->search($this->search)->select('hr_employees.id')))
            ->tap(fn ($q) => $this->applyFilterBuilder($q))
            ->orderByDesc('effective_date')->orderByDesc('id');

        return view('modules.hr.transfers', ['page' => $query->paginate($this->perPage), 'canCancel' => auth()->user()->can('hr.transfers.cancel'), 'builder' => $this->filterBuilderData()])->title('Employee Transfers');
    }
}
