<?php

namespace App\Modules\HR\Livewire;

use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\HR\Actions\ConfirmEmployment;
use App\Modules\HR\Actions\ExtendConfirmationPeriod;
use App\Modules\HR\Enums\SeriesKey;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\HrSettings;
use App\Modules\HR\Services\NumberingService;
use App\Modules\HR\Support\PickLists;
use App\Modules\Organisation\Services\CompanySettings;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Employment Confirmations: upcoming, overdue, completed and extended. Confirming is always an explicit action. */
class Confirmations extends Component
{
    use HandlesActions, HasFilterBuilder, WithPagination;

    public const VIEWS = ['upcoming' => 'Upcoming', 'overdue' => 'Overdue', 'completed' => 'Completed', 'extended' => 'Extended'];

    #[Url]
    public string $view = 'upcoming';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public int $perPage = 15;

    #[Locked]
    public ?string $modal = null;

    #[Locked]
    public ?int $targetId = null;

    /** @var array<string, mixed> */
    public array $modalForm = [];

    public function mount(): void
    {
        abort_unless(auth()->user()->can('hr.confirmations.view'), 403);
        $this->view = array_key_exists($this->view, self::VIEWS) ? $this->view : 'upcoming';
    }

    public function updating(string $property): void
    {
        $property === 'search' && $this->resetPage();
    }

    public function updatedView(): void
    {
        $this->view = array_key_exists($this->view, self::VIEWS) ? $this->view : 'upcoming';
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array($this->perPage, [10, 15, 25, 50, 100], true) ? $this->perPage : 15;
        $this->resetPage();
    }

    private function query(): Builder
    {
        $q = Employee::query()->visibleTo(auth()->user())->with(['division:id,name', 'department:id,name', 'designation:id,name']);
        trim($this->search) !== '' && $q->search($this->search);
        $this->applyFilterBuilder($q);
        $open = fn () => $q->where('employment_category', 'temporary')->whereNotIn('status', ['resigned', 'terminated', 'retired']);

        return match ($this->view) {
            'overdue' => $open()->where('expected_confirmation_date', '<', today())->orderBy('expected_confirmation_date'),
            'completed' => $q->where('employment_category', 'permanent')->whereNotNull('confirmation_date')->orderByDesc('confirmation_date'),
            'extended' => $open()->where('confirmation_extensions', '>', 0)->orderBy('expected_confirmation_date'),
            default => $open()->where('expected_confirmation_date', '>=', today())->orderBy('expected_confirmation_date'),
        };
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
    }

    /** @return array<string, array<string, mixed>> */
    protected function filterFields(): array
    {
        $user = auth()->user();

        return [
            'division' => ['label' => 'Business division', 'type' => 'select', 'column' => 'hr_employees.division_id', 'options' => PickLists::divisions($user)],
            'department' => ['label' => 'Department', 'type' => 'select', 'column' => 'hr_employees.department_id', 'options' => PickLists::departments($user)],
            'designation' => ['label' => 'Designation', 'type' => 'select', 'column' => 'designation_id', 'options' => PickLists::designations()],
            'type' => ['label' => 'Employment type', 'type' => 'select', 'column' => 'employment_type_id', 'options' => PickLists::employmentTypes()],
            'joined' => ['label' => 'Date of joining', 'type' => 'date', 'column' => 'date_of_joining'],
            'expected' => ['label' => 'Expected confirmation date', 'type' => 'date', 'column' => 'expected_confirmation_date'],
            'confirmed_on' => ['label' => 'Confirmation date', 'type' => 'date', 'column' => 'confirmation_date'],
        ];
    }

    public function open(string $modal, int $employeeId): void
    {
        $e = Employee::query()->visibleTo(auth()->user())->findOrFail($employeeId);
        abort_unless(in_array($modal, ['confirm', 'extend'], true), 404);
        $this->modal = $modal;
        $this->targetId = $e->id;
        $this->resetErrorBag();
        $this->modalForm = $modal === 'confirm'
            ? ['effective_date' => today()->toDateString(), 'employee_code' => '', 'notes' => '', 'suggested' => app(NumberingService::class)->peek(app(CompanySettings::class)->requireCurrent(), SeriesKey::PermanentEmployee)]
            : ['new_date' => $e->expected_confirmation_date?->addMonthsNoOverflow(1)->toDateString() ?? '', 'reason' => ''];
    }

    public function close(): void
    {
        $this->reset('modal', 'targetId', 'modalForm');
        $this->resetErrorBag();
    }

    public function submit(ConfirmEmployment $confirm, ExtendConfirmationPeriod $extend): void
    {
        $employee = Employee::query()->visibleTo(auth()->user())->findOrFail($this->targetId);
        [$ok] = $this->run(fn () => $this->modal === 'confirm'
            ? $confirm->execute(auth()->user(), $employee, Arr::except($this->modalForm, 'suggested'))
            : $extend->execute(auth()->user(), $employee, $this->modalForm), 'modalForm', $this->modal === 'confirm' ? 'Employment confirmed.' : 'Confirmation date updated.');
        $ok && $this->close();
    }

    public function render(): View
    {
        $user = auth()->user();
        $access = app(EmployeeAccess::class);

        return view('modules.hr.confirmations', [
            'page' => $this->query()->paginate($this->perPage),
            'views' => self::VIEWS, 'reminderDays' => app(HrSettings::class)->reminderDays(),
            'canConfirm' => $user->can('hr.confirmations.confirm'), 'canExtend' => $user->can('hr.confirmations.extend'),
            'canAssignCode' => $user->can('hr.employees.assign-code'),
            'target' => $this->targetId ? Employee::query()->find($this->targetId, ['id', 'display_name', 'employee_code', 'expected_confirmation_date']) : null,
            'access' => $access,
            'builder' => $this->filterBuilderData(),
        ])->title('Employment Confirmations');
    }
}
