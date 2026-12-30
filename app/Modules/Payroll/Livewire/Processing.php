<?php

namespace App\Modules\Payroll\Livewire;

use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\SalaryComponent;
use App\Modules\HR\Support\PickLists;
use App\Modules\Payroll\Actions\GeneratePayroll;
use App\Modules\Payroll\Actions\ManagePayrollInput;
use App\Modules\Payroll\Models\PayrollInput;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Models\Slip;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;

/** Payroll runs, and the manual items that feed them. */
class Processing extends PayrollPage
{
    protected const PERMISSION = 'payroll.runs.view';

    #[Url]
    public string $tab = 'runs';

    public string $month = '';

    public string $division = '';

    public bool $adding = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $this->month = today()->subMonth()->format('Y-m');
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function generate(GeneratePayroll $action)
    {
        [$ok, $result] = $this->run(fn () => $action->execute(auth()->user(), $this->month, (int) $this->division ?: null));
        if (! $ok) {
            return null;
        }
        $this->toast('success', "{$result['slips']} slip(s) generated".($result['skipped'] ? ", {$result['skipped']} already covered elsewhere." : '.'));

        return $this->redirectRoute('payroll.runs.show', $result['run']->id, navigate: true);
    }

    public function openInput(): void
    {
        $this->form = ['employee_id' => '', 'date' => today()->toDateString(), 'kind' => 'earning', 'salary_component_id' => '', 'quantity' => '', 'amount' => '', 'note' => ''];
        $this->resetErrorBag();
        $this->adding = true;
    }

    public function closeModal(): void
    {
        $this->reset('adding', 'form');
        $this->resetErrorBag();
    }

    public function saveInput(ManagePayrollInput $action): void
    {
        [$ok] = $this->run(fn () => $action->save(auth()->user(), $this->form), 'form', 'Item recorded. It counts once someone else approves it.');
        $ok && $this->closeModal();
    }

    public function decide(int $id, string $what, ManagePayrollInput $action): void
    {
        abort_unless(auth()->user()->can('payroll.inputs.view'), 403);
        $item = PayrollInput::query()->findOrFail($id);
        $this->run(fn () => $what === 'approve' ? $action->approve(auth()->user(), $item) : $action->cancel(auth()->user(), $item), '', 'Item updated.');
    }

    public function render(): View
    {
        $user = auth()->user();
        $tab = $this->tab === 'inputs' && $user->can('payroll.inputs.view') ? 'inputs' : 'runs';
        $visible = fn () => Employee::query()->visibleTo($user)->select('hr_employees.id');

        return view('modules.payroll.processing', [
            'active' => $tab,
            'tabs' => ['runs' => 'Payroll runs'] + ($user->can('payroll.inputs.view') ? ['inputs' => 'Earnings & deductions'] : []),
            'runs' => $tab === 'runs' ? PayrollRun::query()->with('division:id,name')
                // Only runs that hold something the viewer may see.
                ->where(fn ($q) => $q->whereIn('id', Slip::query()->visibleTo($user)->select('run_id'))->orWhere('created_by', $user->id))
                ->withCount(['slips', 'slips as blocked_count' => fn ($q) => $q->whereJsonLength('blockers', '>', 0)])->orderByDesc('period_start')->orderByDesc('id')->paginate(15) : null,
            'inputs' => $tab === 'inputs' ? PayrollInput::query()->whereIn('employee_id', $visible())->with(['employee:id,display_name,employee_code', 'component:id,name'])->orderByDesc('id')->paginate(15) : null,
            'divisions' => PickLists::divisions($user),
            'employees' => $this->adding ? $this->employeeChoices() : [],
            'components' => $this->adding ? SalaryComponent::query()->where('is_active', true)->where('is_basic', false)->whereIn('classification', ['earning', 'deduction'])->orderBy('name')->get() : collect(),
            'breadcrumbs' => $this->crumbs(['Payroll Processing' => null]),
        ])->title('Payroll Processing');
    }
}
