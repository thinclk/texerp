<?php

namespace App\Modules\Attendance\Livewire;

use App\Modules\Attendance\Actions\ReviewException;
use App\Modules\Attendance\Livewire\Concerns\AttendancePage;
use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\HR\Models\Employee;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Exceptions extends Component
{
    public bool $embedded = false;

    use AttendancePage, HasFilterBuilder, WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $show = 'unresolved';

    #[Url]
    public int $perPage = 25;

    #[Locked]
    public ?int $reviewing = null;

    /** @var array<string, string> */
    public array $form = [];

    public function mount(): void
    {
        $this->allow('attendance.exceptions.view');
    }

    public function updating(string $property): void
    {
        in_array($property, ['search', 'show'], true) && $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = $this->cleanPerPage($this->perPage, 25);
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
    }

    private function find(int $id): AttendanceException
    {
        $this->allow('attendance.exceptions.view');

        return AttendanceException::query()->visibleTo(auth()->user())->findOrFail($id);
    }

    public function review(int $id): void
    {
        $this->allow('attendance.exceptions.review');
        $x = $this->find($id);
        $this->reviewing = $x->id;
        $this->form = ['status' => $x->status === 'open' ? 'under_review' : $x->status, 'note' => (string) $x->note];
    }

    public function closeModal(): void
    {
        $this->reset('reviewing', 'form');
        $this->resetErrorBag();
    }

    public function save(ReviewException $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->find((int) $this->reviewing), $this->form), 'form', 'Exception updated.');
        $ok && $this->closeModal();
    }

    protected function filterFields(): array
    {
        return [
            'type' => ['label' => 'Type', 'type' => 'select', 'column' => 'type', 'options' => AttendanceException::TYPES],
            'status' => ['label' => 'Status', 'type' => 'select', 'column' => 'status', 'options' => AttendanceException::STATUSES],
            'severity' => ['label' => 'Severity', 'type' => 'select', 'column' => 'severity', 'options' => ['critical' => 'Critical', 'warning' => 'Warning']],
            'date' => ['label' => 'Date', 'type' => 'date', 'column' => 'date'],
        ];
    }

    public function render(): View
    {
        $this->allow('attendance.exceptions.view');
        $term = trim($this->search);

        return view('modules.attendance.exceptions', [
            'page' => AttendanceException::query()->visibleTo(auth()->user())->with(['employee:id,display_name,employee_code', 'reviewer:id,name'])
                ->when($this->show === 'unresolved', fn ($q) => $q->whereIn('status', AttendanceException::UNRESOLVED))
                ->when($term !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->search($term)->select('hr_employees.id')))
                ->tap(fn ($q) => $this->applyFilterBuilder($q))
                ->orderByDesc('date')->orderByDesc('id')->paginate($this->perPage),
            'builder' => $this->filterBuilderData(),
            'canReview' => auth()->user()->can('attendance.exceptions.review'),
            'item' => $this->reviewing ? $this->find($this->reviewing) : null,
            'breadcrumbs' => $this->breadcrumbs('Attendance Exceptions'),
        ])->title('Attendance Exceptions');
    }
}
