<?php

namespace App\Modules\HR\Livewire\Scheduling;

use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\HR\Actions\CancelRosterEntry;
use App\Modules\HR\Actions\CopySchedule;
use App\Modules\HR\Actions\ScheduleShifts;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\RosterEntry;
use App\Modules\HR\Models\ShiftAssignment;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Services\ScheduleResolver;
use App\Modules\HR\Support\PickLists;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** The planned schedule by week or month. Shows what is scheduled, never who attended. */
class Roster extends Component
{
    use HandlesActions, HasFilterBuilder, WithPagination;

    #[Url]
    public string $view = 'week';

    #[Url]
    public string $date = '';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public int $perPage = 25;

    /** @var list<string> */
    public array $selected = [];

    public ?string $modal = null;

    public ?int $cellEmployee = null;

    public string $cellDate = '';

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        abort_unless(auth()->user()->can('hr.roster.view'), 403);
        $this->date === '' && $this->date = today()->toDateString();
    }

    public function updating(string $property): void
    {
        $property === 'search' && $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array($this->perPage, [10, 15, 25, 50, 100], true) ? $this->perPage : 25;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
    }

    private function anchor(): CarbonImmutable
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) && strtotime($this->date) ? CarbonImmutable::parse($this->date) : CarbonImmutable::today();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(): array
    {
        $a = $this->anchor();

        return $this->view === 'month' ? [$a->startOfMonth(), $a->endOfMonth()->startOfDay()] : [$a->startOfWeek(), $a->startOfWeek()->addDays(6)];
    }

    public function step(int $direction): void
    {
        $a = $this->anchor();
        $this->date = ($this->view === 'month' ? $a->startOfMonth()->addMonths($direction) : $a->addWeeks($direction))->toDateString();
    }

    public function goToday(): void
    {
        $this->date = today()->toDateString();
    }

    public function closeModal(): void
    {
        $this->reset('modal', 'form', 'cellEmployee', 'cellDate');
        $this->resetErrorBag();
    }

    private function employee(int $id): Employee
    {
        return Employee::query()->visibleTo(auth()->user())->findOrFail($id);
    }

    public function openCell(int $employeeId, string $date): void
    {
        $this->closeModal();
        $this->employee($employeeId);
        abort_unless((bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $date), 404);
        $entry = RosterEntry::query()->active()->where('employee_id', $employeeId)->whereDate('date', $date)->first();
        $this->cellEmployee = $employeeId;
        $this->cellDate = $date;
        $this->form = ['kind' => $entry?->kind ?? 'shift', 'shift_type_id' => (string) ($entry?->shift_type_id ?? ''), 'reason' => '', 'notes' => ''];
        $this->modal = 'cell';
    }

    public function openSchedule(): void
    {
        abort_unless(auth()->user()->can('hr.roster.schedule') && $this->selected !== [], 403);
        $this->closeModal();
        [$from] = $this->period();
        $from = $from->max(CarbonImmutable::today());
        $this->form = ['kind' => 'shift', 'shift_type_id' => '', 'from' => $from->toDateString(), 'to' => $from->toDateString(),
            'weekdays' => ['1', '2', '3', '4', '5', '6'], 'reason' => '', 'notes' => ''];
        $this->modal = 'schedule';
    }

    public function openCopy(): void
    {
        abort_unless(auth()->user()->can('hr.roster.schedule') && $this->selected !== [], 403);
        $this->closeModal();
        [$from, $to] = $this->period();
        $next = $this->view === 'month' ? $from->addMonth() : $from->addWeek();
        $this->form = ['source_from' => $from->toDateString(), 'source_to' => $to->toDateString(), 'target_from' => $next->max(CarbonImmutable::today())->toDateString()];
        $this->modal = 'copy';
    }

    public function saveCell(ScheduleShifts $action): void
    {
        [$ok, $count] = $this->run(fn () => $action->execute(auth()->user(), [$this->employee((int) $this->cellEmployee)->id], [$this->cellDate], $this->form), 'form');
        if ($ok) {
            $this->toast($count ? 'success' : 'info', $count ? 'Schedule saved.' : 'Nothing changed.');
            $this->closeModal();
        }
    }

    public function saveSchedule(ScheduleShifts $action): void
    {
        $dates = [];
        $from = strtotime((string) ($this->form['from'] ?? ''));
        $to = strtotime((string) ($this->form['to'] ?? ''));
        $weekdays = array_map('intval', (array) ($this->form['weekdays'] ?? []));
        for ($day = $from ? CarbonImmutable::parse($this->form['from']) : null, $i = 0; $day && $to && $day->getTimestamp() <= $to && $i < 120; $day = $day->addDay(), $i++) {
            in_array($day->dayOfWeekIso, $weekdays, true) && $dates[] = $day->toDateString();
        }
        $ids = $this->visibleSelected();
        [$ok, $count] = $this->run(fn () => $action->execute(auth()->user(), $ids, $dates, $this->form), 'form');
        if ($ok) {
            $this->toast('success', "{$count} schedule entries saved.");
            $this->closeModal();
            $this->selected = [];
        }
    }

    public function saveCopy(CopySchedule $action): void
    {
        $ids = $this->visibleSelected();
        [$ok, $result] = $this->run(fn () => $action->execute(auth()->user(), $ids, $this->form), 'form');
        if ($ok) {
            $this->toast($result['skipped'] ? 'warning' : 'success', "{$result['copied']} entries copied.".($result['skipped'] ? " {$result['skipped']} skipped (weekly off or holiday)." : ''));
            $this->closeModal();
            $this->selected = [];
        }
    }

    public function cancelEntry(int $id, CancelRosterEntry $action): void
    {
        $entry = RosterEntry::query()->whereIn('employee_id', Employee::query()->visibleTo(auth()->user())->select('hr_employees.id'))->findOrFail($id);
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $entry), 'form', 'Override cancelled.');
        $ok && $this->closeModal();
    }

    /** @return list<int> the ticked employees that are really visible */
    private function visibleSelected(): array
    {
        return Employee::query()->visibleTo(auth()->user())->whereIn('hr_employees.id', array_map('intval', $this->selected))->pluck('hr_employees.id')->all();
    }

    protected function filterFields(): array
    {
        $user = auth()->user();
        [$from, $to] = $this->period();

        return [
            'division' => ['label' => 'Division', 'type' => 'select', 'column' => 'hr_employees.division_id', 'options' => PickLists::divisions($user)],
            'department' => ['label' => 'Department', 'type' => 'select', 'column' => 'hr_employees.department_id', 'options' => PickLists::departments($user)],
            'section' => ['label' => 'Operational section', 'type' => 'select', 'column' => 'hr_employees.section_id', 'options' => PickLists::sections($user)],
            'shift' => ['label' => 'Shift', 'type' => 'select', 'options' => ShiftType::query()->orderBy('name')->pluck('name', 'id')->all(),
                'apply' => fn (Builder $q, string $v) => $q->where(fn ($w) => $w
                    ->whereIn('hr_employees.id', ShiftAssignment::query()->overlapping($from->toDateString(), $to->toDateString())->where('shift_type_id', $v)->select('employee_id'))
                    ->orWhereIn('hr_employees.id', RosterEntry::query()->active()->whereBetween('date', [$from->toDateString(), $to->toDateString()])->where('shift_type_id', $v)->select('employee_id')))],
        ];
    }

    public function render(ScheduleResolver $resolver): View
    {
        $user = auth()->user();
        $this->view = $this->view === 'month' ? 'month' : 'week';
        [$from, $to] = $this->period();
        $days = [];
        for ($day = $from; $day <= $to; $day = $day->addDay()) {
            $days[] = $day;
        }

        $leavers = [EmploymentStatus::Resigned->value, EmploymentStatus::Terminated->value, EmploymentStatus::Retired->value];
        $query = Employee::query()->visibleTo($user)
            ->where(fn ($q) => $q->whereNotIn('status', $leavers)->orWhereDate('last_working_date', '>=', $from))
            ->whereDate('date_of_joining', '<=', $to)
            ->when(trim($this->search) !== '', fn ($q) => $q->search($this->search))
            ->tap(fn ($q) => $this->applyFilterBuilder($q))
            ->orderBy('display_name')->orderBy('hr_employees.id');
        $page = $query->paginate($this->perPage);

        $cell = null;
        $history = collect();
        if ($this->modal === 'cell' && $this->cellEmployee) {
            $employee = $this->employee($this->cellEmployee);
            $cell = ['employee' => $employee, 'schedule' => $resolver->resolve($employee, $this->cellDate)];
            $history = RosterEntry::query()->with(['shiftType:id,name', 'author:id,name'])->where('employee_id', $employee->id)->whereDate('date', $this->cellDate)->latest('id')->get();
        }

        return view('modules.hr.scheduling.roster', [
            'page' => $page,
            'schedules' => $resolver->resolveRange($page->getCollection(), $from->toDateString(), $to->toDateString()),
            'days' => $days, 'from' => $from, 'to' => $to,
            'builder' => $this->filterBuilderData(),
            'shifts' => $this->modal ? ShiftType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all() : [],
            'cell' => $cell, 'history' => $history,
            'canSchedule' => $user->can('hr.roster.schedule'),
            'canOverride' => $user->can('hr.roster.override') || $user->can('hr.roster.schedule'),
            'canCancel' => $user->can('hr.roster.cancel'),
        ])->title('Shift Roster');
    }
}
