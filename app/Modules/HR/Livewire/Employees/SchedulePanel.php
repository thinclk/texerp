<?php

namespace App\Modules\HR\Livewire\Employees;

use App\Modules\HR\Actions\AssignShift;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\ScheduleResolver;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The Work Schedule tab of an employee. */
class SchedulePanel extends Component
{
    use HandlesActions;

    #[Locked]
    public int $employeeId;

    public bool $assigning = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(int $employeeId): void
    {
        $this->employeeId = $employeeId;
        $this->employee();
    }

    private function employee(): Employee
    {
        $user = auth()->user();
        abort_unless($user->can('hr.shift-assignments.view') || $user->can('hr.roster.view'), 403);

        return Employee::query()->visibleTo($user)->findOrFail($this->employeeId);
    }

    public function openAssign(): void
    {
        $this->resetErrorBag();
        $this->form = ['shift_type_id' => '', 'effective_from' => today()->toDateString(), 'effective_to' => '', 'notes' => ''];
        $this->assigning = true;
    }

    public function closeModal(): void
    {
        $this->reset('assigning', 'form');
        $this->resetErrorBag();
    }

    public function save(AssignShift $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), [$this->employee()->id], $this->form), 'form', 'Shift assigned.');
        $ok && $this->closeModal();
    }

    public function render(ScheduleResolver $resolver): View
    {
        $user = auth()->user();
        $employee = $this->employee();
        $today = today()->toDateString();
        $days = $resolver->resolveRange(collect([$employee]), $today, today()->addDays(13)->toDateString())[$employee->id];
        $history = $user->can('hr.shift-assignments.view')
            ? $employee->shiftAssignments()->with(['shiftType:id,name', 'calendar:id,name'])->orderByDesc('effective_from')->orderByDesc('id')->limit(15)->get()
            : collect();

        return view('modules.hr.employees.schedule', [
            'days' => $days,
            'today' => $days[$today],
            'next' => collect($days)->first(fn ($s) => $s->date > $today && $s->isScheduled()),
            'history' => $history,
            'current' => $history->first(fn ($a) => $a->phase() === 'current'),
            'shifts' => $this->assigning ? ShiftType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all() : [],
            'canAssign' => app(EmployeeAccess::class)->can($user, 'hr.shift-assignments.create', $employee),
        ]);
    }
}
