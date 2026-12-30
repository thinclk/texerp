<?php

namespace App\Modules\Payroll\Livewire;

use App\Modules\HR\Models\CompensationAssignment;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\SalaryComponent;
use App\Modules\Payroll\Actions\AssignSalaryStructure;
use App\Modules\Payroll\Actions\SaveSalaryStructure;
use App\Modules\Payroll\Models\SalaryStructure;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class Structures extends PayrollPage
{
    protected const PERMISSION = 'payroll.structures.view';

    #[Url]
    public string $tab = 'structures';

    #[Url(as: 'q')]
    public string $search = '';

    public bool $editing = false;

    #[Locked]
    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function updated(string $property): void
    {
        in_array($property, ['tab', 'search'], true) && $this->resetPage();
    }

    public function edit(?int $id = null): void
    {
        abort_unless(auth()->user()->can('payroll.structures.update'), 403);
        $s = $id ? SalaryStructure::query()->with('lines')->findOrFail($id) : null;
        $this->editingId = $s?->id;
        $this->form = [
            'code' => $s?->code ?? '', 'name' => $s?->name ?? '', 'description' => $s?->description ?? '', 'effective_from' => $s?->effective_from->toDateString() ?? today()->startOfMonth()->toDateString(),
            'effective_to' => $s?->effective_to?->toDateString() ?? '', 'is_active' => $s?->is_active ?? true,
            'lines' => $s?->lines->map(fn ($l) => ['salary_component_id' => (string) $l->salary_component_id, 'method' => $l->method, 'value' => $l->value === null ? '' : (string) (float) $l->value,
                'base_codes' => (string) $l->base_codes, 'formula' => (string) $l->formula, 'max_absent_days' => $l->max_absent_days === null ? '' : (string) (float) $l->max_absent_days, 'sequence' => $l->sequence])->all() ?? [],
        ];
        $this->resetErrorBag();
        $this->editing = true;
    }

    public function addLine(): void
    {
        $this->form['lines'][] = ['salary_component_id' => '', 'method' => 'fixed', 'value' => '', 'base_codes' => 'BASIC', 'formula' => '', 'max_absent_days' => '', 'sequence' => (count($this->form['lines']) + 1) * 10];
    }

    public function removeLine(int $index): void
    {
        unset($this->form['lines'][$index]);
        $this->form['lines'] = array_values($this->form['lines']);
    }

    public function closeModal(): void
    {
        $this->reset('editing', 'editingId', 'form');
        $this->resetErrorBag();
    }

    public function save(SaveSalaryStructure $action): void
    {
        $existing = $this->editingId ? SalaryStructure::query()->findOrFail($this->editingId) : null;
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->form, $existing), 'form', 'Salary structure saved.');
        $ok && $this->closeModal();
    }

    public function assign(int $assignmentId, string $structureId, AssignSalaryStructure $action): void
    {
        abort_unless(auth()->user()->can('hr.compensation.view'), 403);
        $this->run(fn () => $action->execute(auth()->user(), CompensationAssignment::query()->findOrFail($assignmentId), (int) $structureId ?: null), '', 'Structure assigned.');
    }

    public function render(): View
    {
        $user = auth()->user();
        $assignable = $user->can('hr.compensation.view');
        $tab = $this->tab === 'assignments' && $assignable ? 'assignments' : 'structures';
        $term = trim($this->search);

        return view('modules.payroll.structures', [
            'active' => $tab,
            'tabs' => ['structures' => 'Structures'] + ($assignable ? ['assignments' => 'Salary assignments'] : []),
            'structures' => SalaryStructure::query()->withCount('lines')->orderBy('name')->get(),
            'page' => $tab === 'assignments' ? CompensationAssignment::query()->with(['calculationType:id,name'])
                ->whereIn('employee_id', Employee::query()->visibleTo($user)->when($term !== '', fn ($q) => $q->search($term))->select('hr_employees.id'))
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', today()))->orderBy('employee_id')->orderBy('effective_from')->paginate(25) : null,
            'names' => $tab === 'assignments' ? Employee::query()->visibleTo($user)->get(['id', 'display_name', 'employee_code'])->keyBy('id') : collect(),
            'components' => $this->editing ? SalaryComponent::query()->where('is_active', true)->where('is_basic', false)->orderBy('name')->get() : collect(),
            'canEdit' => $user->can('payroll.structures.update'),
            'breadcrumbs' => $this->crumbs(['Salary Structures & Assignments' => null]),
        ])->title('Salary Structures');
    }
}
