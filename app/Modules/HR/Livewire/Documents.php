<?php

namespace App\Modules\HR\Livewire;

use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeDocument;
use App\Modules\HR\Support\PickLists;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Cross-employee document register (metadata only). Each file is still authorised again when downloaded. */
class Documents extends Component
{
    use HasFilterBuilder, WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public int $perPage = 15;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('hr.documents.view'), 403);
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

    protected function filterFields(): array
    {
        return [
            'type' => ['label' => 'Document type', 'type' => 'select', 'column' => 'document_type_id', 'options' => PickLists::documentTypes()],
            'expiry' => ['label' => 'Expiry status', 'type' => 'select', 'options' => ['expired' => 'Expired', 'expiring' => 'Expiring in 30 days', 'none' => 'No expiry date'], 'apply' => fn ($q, string $v) => match ($v) {
                'expired' => $q->whereDate('expiry_date', '<', today()),
                'expiring' => $q->whereBetween('expiry_date', [today(), today()->addDays(30)]),
                default => $q->whereNull('expiry_date'),
            }],
            'title' => ['label' => 'Title', 'type' => 'text', 'column' => 'title'],
            'expires' => ['label' => 'Expiry date', 'type' => 'date', 'column' => 'expiry_date'],
            'issued' => ['label' => 'Issue date', 'type' => 'date', 'column' => 'issue_date'],
        ];
    }

    public function render(): View
    {
        $query = EmployeeDocument::query()->with(['employee:id,display_name,employee_code', 'type:id,name'])->where('is_current', true)
            ->whereIn('employee_id', Employee::query()->visibleTo(auth()->user())->select('hr_employees.id'))
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%')
                ->orWhereIn('employee_id', Employee::query()->search($this->search)->select('hr_employees.id'))))
            ->tap(fn ($q) => $this->applyFilterBuilder($q))
            ->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderByDesc('id');

        return view('modules.hr.documents', ['page' => $query->paginate($this->perPage), 'builder' => $this->filterBuilderData()])->title('Employee Documents');
    }
}
