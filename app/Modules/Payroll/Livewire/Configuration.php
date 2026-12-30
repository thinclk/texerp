<?php

namespace App\Modules\Payroll\Livewire;

use App\Modules\Payroll\Actions\SavePayrollSettings;
use App\Modules\Payroll\Actions\SaveStatutoryRule;
use App\Modules\Payroll\Models\StatutoryRule;
use App\Modules\Payroll\Services\PayrollSettings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class Configuration extends PayrollPage
{
    protected const PERMISSION = 'payroll.settings.view';

    /** @var array<string, string> */
    public array $settings = [];

    public bool $editing = false;

    #[Locked]
    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(PayrollSettings $settings): void
    {
        $this->settings = array_map(strval(...), $settings->all());
    }

    public function saveSettings(SavePayrollSettings $action): void
    {
        $this->run(fn () => $action->execute(auth()->user(), $this->settings), 'settings', 'Payroll settings saved.');
    }

    public function editRule(?int $id = null): void
    {
        abort_unless(auth()->user()->can('payroll.settings.update'), 403);
        $r = $id ? StatutoryRule::query()->findOrFail($id) : null;
        $this->editingId = $r?->id;
        $this->form = [
            'code' => $r?->code ?? '', 'name' => $r?->name ?? '', 'kind' => $r?->kind ?? 'contribution', 'effective_from' => $r?->effective_from->toDateString() ?? '',
            'employee_rate' => $r?->employee_rate === null ? '' : (string) (float) $r->employee_rate, 'employer_rate' => $r?->employer_rate === null ? '' : (string) (float) $r->employer_rate,
            'base_codes' => $r?->base_codes ?? 'BASIC', 'requires_epf_registration' => $r?->requires_epf_registration ?? false,
            'slabs' => collect($r?->slabs)->map(fn ($s) => ($s['upto'] ?? 'above').' = '.$s['rate'])->implode("\n"), 'is_active' => $r?->is_active ?? false, 'verification_note' => $r?->verification_note ?? '',
        ];
        $this->resetErrorBag();
        $this->editing = true;
    }

    public function closeModal(): void
    {
        $this->reset('editing', 'editingId', 'form');
        $this->resetErrorBag();
    }

    public function saveRule(SaveStatutoryRule $action): void
    {
        $existing = $this->editingId ? StatutoryRule::query()->findOrFail($this->editingId) : null;
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->form, $existing), 'form', 'Rule saved.');
        $ok && $this->closeModal();
    }

    public function render(): View
    {
        return view('modules.payroll.configuration', [
            'fields' => PayrollSettings::FIELDS,
            'rules' => StatutoryRule::query()->orderBy('code')->orderByDesc('effective_from')->get(),
            'canUpdate' => auth()->user()->can('payroll.settings.update'),
            'breadcrumbs' => $this->crumbs(['Payroll Configuration' => null]),
        ])->title('Payroll Configuration');
    }
}
