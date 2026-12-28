<?php

namespace App\Modules\HR\Livewire\Employees;

use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\HR\Actions\ChangeEmploymentStatus;
use App\Modules\HR\Enums\EmploymentCategory;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\HrSettings;
use App\Modules\HR\Support\PickLists;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Employee list. Thin: filters, selection and paging; every change goes through the Actions. Always limited to the viewer's scope. */
class Index extends Component
{
    use HandlesActions, HasFilterBuilder, WithPagination;

    public const COLUMNS = [
        'code' => 'Code', 'name' => 'Name', 'category' => 'Category', 'epf' => 'EPF', 'type' => 'Employment type', 'division' => 'Division',
        'department' => 'Department', 'section' => 'Section', 'designation' => 'Designation', 'status' => 'Status', 'joined' => 'Joined', 'confirmation' => 'Confirmation',
    ];

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $sort = 'name';

    #[Url]
    public string $dir = 'asc';

    #[Url]
    public int $perPage = 15;

    /** @var list<string> */
    public array $columns = ['code', 'name', 'category', 'epf', 'type', 'division', 'department', 'designation', 'status', 'joined'];

    /** @var array<int, string> */
    public array $selected = [];

    public bool $selectPage = false;

    #[Locked]
    public ?string $bulk = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Employee::class);
        $saved = session('hr.employee_columns');
        if (is_array($saved)) {
            $this->columns = array_values(array_intersect($saved, array_keys(self::COLUMNS)));
        }
    }

    public function updating(string $property): void
    {
        if ($property === 'search' || str_starts_with($property, 'filter')) {
            $this->resetPage();
            $this->clearSelection();
        }
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array($this->perPage, [10, 15, 25, 50, 100], true) ? $this->perPage : 15;
        $this->resetPage();
    }

    public function updatedColumns(): void
    {
        $this->columns = array_values(array_intersect($this->columns, array_keys(self::COLUMNS)));
        session(['hr.employee_columns' => $this->columns]);
    }

    public function sortBy(string $column): void
    {
        if (! in_array($column, ['code', 'name', 'joined', 'status', 'category'], true)) {
            return;
        }
        $this->dir = $this->sort === $column && $this->dir === 'asc' ? 'desc' : 'asc';
        $this->sort = $column;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedSelectPage(bool $on): void
    {
        $this->selected = $on ? $this->query()->forPage($this->getPage(), $this->perPage)->pluck('hr_employees.id')->map(fn ($id) => (string) $id)->all() : [];
    }

    public function updatedSelected(): void
    {
        $this->selectPage = false;
    }

    public function clearSelection(): void
    {
        $this->reset('selected', 'selectPage', 'bulk');
    }

    public function askBulk(string $status): void
    {
        $this->bulk = in_array($status, ['active', 'inactive', 'suspended'], true) && auth()->user()->can('hr.employees.manage-status') ? $status : null;
    }

    public function clearBulk(): void
    {
        $this->reset('bulk');
    }

    /** Each ticked employee goes through ChangeEmploymentStatus (permission, scope, audit per record). */
    public function applyBulk(ChangeEmploymentStatus $action): void
    {
        if (! $this->bulk) {
            return;
        }
        $done = 0;
        $skipped = [];
        foreach ($this->query()->whereIn('hr_employees.id', array_map('intval', $this->selected))->get() as $employee) {
            [$ok] = $this->run(fn () => $action->execute(auth()->user(), $employee, ['status' => $this->bulk]));
            $ok ? $done++ : $skipped[] = $employee->employee_code;
        }
        $status = $this->bulk;
        $this->clearSelection();
        $this->toast($skipped === [] ? 'success' : 'warning', "Status set to {$status}: {$done} employee(s)".($skipped === [] ? '.' : '; not changed: '.implode(', ', array_slice($skipped, 0, 5)).'.'));
    }

    /** @return array<string, array<string, mixed>> */
    protected function filterFields(): array
    {
        $user = auth()->user();
        $fields = [
            'category' => ['label' => 'Employment category', 'type' => 'select', 'column' => 'employment_category', 'options' => collect(EmploymentCategory::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()],
            'status' => ['label' => 'Employment status', 'type' => 'select', 'column' => 'status', 'options' => collect(EmploymentStatus::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()],
            'type' => ['label' => 'Employment type', 'type' => 'select', 'column' => 'employment_type_id', 'options' => PickLists::employmentTypes()],
            'division' => ['label' => 'Business division', 'type' => 'select', 'column' => 'hr_employees.division_id', 'options' => PickLists::divisions($user)],
            'department' => ['label' => 'Department', 'type' => 'select', 'column' => 'hr_employees.department_id', 'options' => PickLists::departments($user)],
            'section' => ['label' => 'Operational section', 'type' => 'select', 'column' => 'section_id', 'options' => PickLists::sections($user)],
            'designation' => ['label' => 'Designation', 'type' => 'select', 'column' => 'designation_id', 'options' => PickLists::designations()],
            'confirmation' => ['label' => 'Confirmation status', 'type' => 'select', 'options' => ['upcoming' => 'Approaching confirmation', 'overdue' => 'Overdue for confirmation', 'confirmed' => 'Confirmed'], 'apply' => function (Builder $q, string $v) {
                $days = app(HrSettings::class)->reminderDays();
                match ($v) {
                    'overdue' => $q->where('employment_category', 'temporary')->where('expected_confirmation_date', '<', today()),
                    'upcoming' => $q->where('employment_category', 'temporary')->whereBetween('expected_confirmation_date', [today(), today()->addDays($days)]),
                    default => $q->where('employment_category', 'permanent')->whereNotNull('confirmation_date'),
                };
            }],
            'joined' => ['label' => 'Date of joining', 'type' => 'date', 'column' => 'date_of_joining'],
            'expected' => ['label' => 'Expected confirmation date', 'type' => 'date', 'column' => 'expected_confirmation_date'],
            'confirmed_on' => ['label' => 'Confirmation date', 'type' => 'date', 'column' => 'confirmation_date'],
        ];
        // EPF state only for people who may see it.
        if ($user->can('hr.epf.view')) {
            $fields['epf'] = ['label' => 'EPF registration', 'type' => 'select', 'options' => ['registered' => 'EPF Registered', 'not_registered' => 'Confirmed Not Registered', 'not_recorded' => 'EPF not recorded'], 'apply' => fn (Builder $q, string $v) => $v === 'not_recorded'
                ? $q->whereDoesntHave('epf')
                : $q->whereHas('epf', fn ($e) => $e->where('status', $v))];
        }

        return $fields;
    }

    private function query(): Builder
    {
        $user = auth()->user();
        $query = Employee::query()->visibleTo($user)->with(['division:id,name', 'department:id,name', 'designation:id,name', 'employmentType:id,name', 'section:id,name', 'epf:id,employee_id,status']);

        if (trim($this->search) !== '') {
            $query->search($this->search);
        }
        $query = $this->applyFilterBuilder($query);

        $column = ['code' => 'employee_code', 'name' => 'display_name', 'joined' => 'date_of_joining', 'status' => 'status', 'category' => 'employment_category'][$this->sort] ?? 'display_name';

        return $query->orderBy($column, $this->dir === 'desc' ? 'desc' : 'asc')->orderBy('hr_employees.id');
    }

    public function render(): View
    {
        $user = auth()->user();
        $page = $this->query()->paginate($this->perPage);

        return view('modules.hr.employees.index', [
            'page' => $page,
            'canCreate' => $user->can('create', Employee::class),
            'canStatus' => $user->can('hr.employees.manage-status'),
            'canEpf' => $user->can('hr.epf.view'),
            'canPhoto' => $user->can('hr.personal.view'),
            'columnsAll' => self::COLUMNS,
            'visible' => array_flip($this->columns),
            'builder' => $this->filterBuilderData(),
            'selectedCount' => count($this->selected),
        ])->title('Employees');
    }
}
