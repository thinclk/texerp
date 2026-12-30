<?php

namespace App\Modules\Attendance\Livewire;

use App\Modules\Attendance\Actions\ProcessAttendance;
use App\Modules\Attendance\Livewire\Concerns\AttendancePage;
use App\Modules\Attendance\Models\ProcessingRun;
use App\Modules\HR\Support\PickLists;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Processing extends Component
{
    public bool $embedded = false;

    use AttendancePage, WithPagination;

    /** @var array<string, mixed> */
    public array $form = [];

    #[Locked]
    public ?array $result = null;

    #[Locked]
    public bool $simulated = false;

    public function mount(): void
    {
        $this->allow('attendance.records.process');
        $yesterday = today()->subDay()->toDateString();
        $this->form = ['from' => $yesterday, 'to' => $yesterday, 'division_id' => '', 'department_id' => '', 'employee_ids' => []];
    }

    public function updatedForm(): void
    {
        $this->reset('result', 'simulated');
    }

    public function preview(ProcessAttendance $action): void
    {
        $this->go($action, true);
    }

    public function process(ProcessAttendance $action): void
    {
        $this->go($action, false);
    }

    private function go(ProcessAttendance $action, bool $simulate): void
    {
        [$ok, $result] = $this->run(fn () => $action->execute(auth()->user(), $this->form, $simulate), 'form');
        if ($ok) {
            $this->result = $result;
            $this->simulated = $simulate;
            $simulate || $this->toast('success', 'Processing finished.');
        }
    }

    public function render(): View
    {
        $this->allow('attendance.records.process');
        $user = auth()->user();

        return view('modules.attendance.processing', [
            'divisions' => PickLists::divisions($user),
            'departments' => PickLists::departments($user),
            'employees' => PickLists::managers($user),
            // Run totals cover the runner's scope, so restricted users only see their own runs.
            'history' => ProcessingRun::query()->with('creator:id,name')
                ->when(! app(AccessScope::class)->isUnrestricted($user), fn ($q) => $q->where('created_by', $user->id))->latest('id')->paginate(10),
            'breadcrumbs' => $this->breadcrumbs('Attendance Processing'),
        ])->title('Attendance Processing');
    }
}
