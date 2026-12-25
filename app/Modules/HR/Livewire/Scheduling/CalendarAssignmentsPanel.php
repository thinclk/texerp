<?php

namespace App\Modules\HR\Livewire\Scheduling;

use App\Modules\HR\Actions\AssignCalendar;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\CalendarAssignment;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\WorkingCalendar;
use App\Modules\HR\Support\PickLists;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Which divisions, departments and employees follow one working calendar. Everyone else follows the default. */
class CalendarAssignmentsPanel extends Component
{
    use HandlesActions;

    #[Locked]
    public int $recordId;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(int $recordId): void
    {
        $this->recordId = $recordId;
        $this->blank();
    }

    private function blank(): void
    {
        $this->form = ['scope_type' => 'department', 'target_id' => '', 'effective_from' => today()->toDateString(), 'effective_to' => ''];
    }

    private function calendar(): WorkingCalendar
    {
        $calendar = WorkingCalendar::query()->findOrFail($this->recordId);
        $this->authorize('view', $calendar);

        return $calendar;
    }

    public function updatedFormScopeType(): void
    {
        $this->form['target_id'] = '';
    }

    public function save(AssignCalendar $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->form + ['working_calendar_id' => $this->calendar()->id]), 'form', 'Calendar assigned.');
        $ok && $this->blank();
    }

    public function end(int $id, AssignCalendar $action): void
    {
        $assignment = CalendarAssignment::query()->where('working_calendar_id', $this->calendar()->id)->findOrFail($id);
        $this->run(fn () => $action->end(auth()->user(), $assignment), '', 'Assignment ended.');
    }

    public function render(): View
    {
        $user = auth()->user();
        $calendar = $this->calendar();
        $scope = app(AccessScope::class);

        // Only assignments whose target the viewer may see.
        $rows = $calendar->assignments()->with(['division', 'department', 'employee'])->orderByDesc('effective_from')->get()
            ->filter(fn ($a) => match ($a->scope_type) {
                'division' => $scope->allowsDivision($user, (int) $a->division_id),
                'department' => $scope->allowsDepartment($user, (int) $a->department_id),
                default => $scope->allowsDivision($user, $a->employee?->division_id) && $scope->allowsDepartment($user, (int) $a->employee?->department_id),
            });
        $canAssign = $user->can('hr.working-calendars.assign');
        $targets = ! $canAssign ? [] : match ($this->form['scope_type']) {
            'division' => PickLists::divisions($user),
            'department' => PickLists::departments($user),
            default => Employee::query()->visibleTo($user)->orderBy('display_name')->limit(1000)->get()->mapWithKeys(fn ($e) => [$e->id => $e->label()])->all(),
        };

        return view('modules.hr.scheduling.calendar-assignments', ['calendar' => $calendar, 'rows' => $rows, 'canAssign' => $canAssign, 'targets' => $targets]);
    }
}
