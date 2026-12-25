<?php

namespace App\Modules\Attendance\Livewire;

use App\Modules\Attendance\Actions\VerifyAttendance;
use App\Modules\Attendance\Livewire\Concerns\AttendancePage;
use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\Attendance\Models\Record;
use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Support\PickLists;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Daily attendance list. */
class Records extends Component
{
    use AttendancePage, HasFilterBuilder, WithPagination;

    public const COLUMNS = [
        'date' => 'Date', 'code' => 'Code', 'name' => 'Employee', 'shift' => 'Shift', 'schedule' => 'Scheduled', 'in' => 'IN', 'out' => 'OUT',
        'worked' => 'Worked', 'flags' => 'Late / early', 'status' => 'Status', 'review' => 'Review',
    ];

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $sort = 'date';

    #[Url]
    public string $dir = 'desc';

    #[Url]
    public int $perPage = 15;

    /** @var list<string> */
    public array $columns = [];

    /** @var list<string> */
    public array $selected = [];

    public bool $selectPage = false;

    public bool $overriding = false;

    public string $overrideReason = '';

    public function mount(): void
    {
        $this->allow('attendance.records.view');
        $this->from = $this->isDate($this->from) ? $this->from : today()->subDays(7)->toDateString();
        $this->to = $this->isDate($this->to) ? $this->to : today()->toDateString();
        $saved = session('attendance.columns');
        $this->columns = is_array($saved) ? array_values(array_intersect($saved, array_keys(self::COLUMNS))) : array_keys(self::COLUMNS);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'from', 'to'], true)) {
            $this->resetPage();
            $this->clearSelection();
        }
    }

    public function updatedPerPage(): void
    {
        $this->perPage = $this->cleanPerPage($this->perPage);
        $this->resetPage();
    }

    public function updatedColumns(): void
    {
        $this->columns = array_values(array_intersect($this->columns, array_keys(self::COLUMNS)));
        session(['attendance.columns' => $this->columns]);
    }

    public function updatedSelectPage(bool $on): void
    {
        $this->selected = $on ? $this->query()->forPage($this->getPage(), $this->perPage)->pluck('hr_attendance_records.id')->map(fn ($i) => (string) $i)->all() : [];
    }

    public function clearSelection(): void
    {
        $this->reset('selected', 'selectPage', 'overriding', 'overrideReason');
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
        $this->clearSelection();
    }

    public function sortBy(string $column): void
    {
        if (in_array($column, ['date', 'status', 'worked'], true)) {
            $this->dir = $this->sort === $column && $this->dir === 'asc' ? 'desc' : 'asc';
            $this->sort = $column;
            $this->resetPage();
        }
    }

    public function askOverride(): void
    {
        $this->allow('attendance.verification.override');
        $this->overriding = true;
    }

    public function closeModal(): void
    {
        $this->reset('overriding', 'overrideReason');
        $this->resetErrorBag();
    }

    public function verify(VerifyAttendance $action, bool $override = false): void
    {
        if ($override && trim($this->overrideReason) === '') {
            $this->addError('overrideReason', 'Give a reason for the override.');

            return;
        }
        [$ok, $result] = $this->run(fn () => $action->execute(auth()->user(), $this->selected, $override ? $this->overrideReason : null));
        if ($ok) {
            $blocked = $result['blocked'];
            $this->toast($blocked ? 'warning' : 'success', "Verified {$result['verified']} record(s).".($blocked ? ' Not verified (pending or critical exceptions): '.implode(', ', array_slice($blocked, 0, 5)).(count($blocked) > 5 ? '…' : '').'.' : ''));
            $this->clearSelection();
        }
    }

    protected function filterFields(): array
    {
        $user = auth()->user();

        return [
            'division' => ['label' => 'Business division', 'type' => 'select', 'column' => 'division_id', 'options' => PickLists::divisions($user)],
            'department' => ['label' => 'Department', 'type' => 'select', 'column' => 'department_id', 'options' => PickLists::departments($user)],
            'shift' => ['label' => 'Shift', 'type' => 'select', 'column' => 'shift_type_id', 'options' => ShiftType::query()->orderBy('name')->pluck('name', 'id')->all()],
            'status' => ['label' => 'Attendance status', 'type' => 'select', 'column' => 'classification', 'options' => Record::CLASSIFICATIONS],
            'review' => ['label' => 'Verification', 'type' => 'select', 'column' => 'review_status', 'options' => Record::REVIEW],
            'exception' => ['label' => 'Exception', 'type' => 'select', 'options' => AttendanceException::TYPES, 'apply' => fn (Builder $q, string $v) => $q->whereJsonContains('exception_codes', $v)],
        ];
    }

    private function query(): Builder
    {
        $query = Record::query()->visibleTo(auth()->user())
            ->when($this->isDate($this->from), fn ($q) => $q->whereDate('date', '>=', $this->from))
            ->when($this->isDate($this->to), fn ($q) => $q->whereDate('date', '<=', $this->to))
            ->when(trim($this->search) !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->search($this->search)->select('hr_employees.id')))
            ->tap(fn ($q) => $this->applyFilterBuilder($q));
        $column = ['date' => 'date', 'status' => 'classification', 'worked' => 'adjusted_minutes'][$this->sort] ?? 'date';

        return $query->orderBy($column, $this->dir === 'asc' ? 'asc' : 'desc')->orderBy('hr_attendance_records.id');
    }

    public function render(): View
    {
        $this->allow('attendance.records.view');
        $user = auth()->user();

        return view('modules.attendance.records', [
            'page' => $this->query()->with('employee:id,display_name,employee_code')->paginate($this->perPage),
            'builder' => $this->filterBuilderData(),
            'columnsAll' => self::COLUMNS,
            'visible' => array_flip($this->columns),
            'canVerify' => $user->can('attendance.verification.verify'),
            'canOverride' => $user->can('attendance.verification.override'),
            'canProcess' => $user->can('attendance.records.process'),
            'breadcrumbs' => $this->breadcrumbs('Daily Attendance'),
        ])->title('Daily Attendance');
    }
}
