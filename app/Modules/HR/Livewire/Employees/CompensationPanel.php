<?php

namespace App\Modules\HR\Livewire\Employees;

use App\Modules\HR\Actions\SaveCompensation;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Support\PickLists;
use App\Modules\Organisation\Services\CompanySettings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Compensation tab. Authorises itself on EVERY request (permission + employee scope); amounts exist only inside this component. */
class CompensationPanel extends Component
{
    use HandlesActions;

    #[Locked]
    public int $employeeId;

    public bool $showForm = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(int $employeeId): void
    {
        $this->employeeId = $employeeId;
        $this->employee();
    }

    private function employee(): Employee
    {
        $employee = Employee::query()->findOrFail($this->employeeId);
        app(EmployeeAccess::class)->ensure(auth()->user(), 'hr.compensation.view', $employee);

        return $employee;
    }

    public function openForm(): void
    {
        $employee = $this->employee();
        abort_unless(auth()->user()->can('hr.compensation.update'), 403);
        $current = $employee->compensation()->with('components')->orderByDesc('effective_from')->first();
        $this->form = [
            'salary_calculation_type_id' => (string) ($current?->salary_calculation_type_id ?? ''),
            'currency_code' => $current?->currency_code ?? app(CompanySettings::class)->currency(),
            'base_rate' => $current ? rtrim(rtrim((string) $current->base_rate, '0'), '.') : '',
            'effective_from' => today()->toDateString(), 'effective_to' => '', 'revision_reason' => '', 'notes' => '',
            'components' => $current ? $current->components->map(fn ($c) => ['salary_component_id' => (string) $c->salary_component_id, 'amount' => (string) $c->amount])->all() : [],
        ];
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->reset('showForm', 'form');
    }

    public function addLine(): void
    {
        $this->form['components'][] = ['salary_component_id' => '', 'amount' => ''];
    }

    public function removeLine(int $i): void
    {
        unset($this->form['components'][$i]);
        $this->form['components'] = array_values($this->form['components']);
    }

    public function save(SaveCompensation $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->employee(), $this->form), 'form', 'Compensation saved.');
        $ok && $this->closeForm();
    }

    public function render(): View
    {
        $employee = $this->employee();

        return view('modules.hr.employees.compensation', [
            'assignments' => $employee->compensation()->with(['calculationType', 'components.component'])->orderByDesc('effective_from')->get(),
            'canUpdate' => auth()->user()->can('hr.compensation.update'),
            'types' => PickLists::salaryTypes(), 'components' => PickLists::salaryComponents(),
        ]);
    }
}
