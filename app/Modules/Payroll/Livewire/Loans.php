<?php

namespace App\Modules\Payroll\Livewire;

use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Actions\ManageLoan;
use App\Modules\Payroll\Models\Loan;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class Loans extends PayrollPage
{
    protected const PERMISSION = 'payroll.loans.view';

    public bool $issuing = false;

    /** @var array<string, mixed> */
    public array $form = [];

    #[Locked]
    public ?int $viewing = null;

    public string $amount = '';

    public string $note = '';

    public string $installment = '';

    public function openNew(): void
    {
        $this->form = ['employee_id' => '', 'type' => 'advance', 'principal' => '', 'installment' => '', 'issue_date' => today()->toDateString(), 'deduct_from' => today()->toDateString(), 'note' => ''];
        $this->resetErrorBag();
        $this->issuing = true;
    }

    private function find(int $id): Loan
    {
        return Loan::query()->whereIn('employee_id', Employee::query()->visibleTo(auth()->user())->select('hr_employees.id'))->with(['employee', 'entries'])->findOrFail($id);
    }

    public function view(int $id): void
    {
        $loan = $this->find($id);
        $this->viewing = $loan->id;
        $this->installment = (string) $loan->installment;
        $this->reset('amount', 'note');
        $this->resetErrorBag();
    }

    public function closeModal(): void
    {
        $this->reset('issuing', 'form', 'viewing', 'amount', 'note', 'installment');
        $this->resetErrorBag();
    }

    public function save(ManageLoan $action): void
    {
        [$ok] = $this->run(fn () => $action->issue(auth()->user(), $this->form), 'form', 'Recorded.');
        $ok && $this->closeModal();
    }

    public function act(string $what, ManageLoan $action): void
    {
        $loan = $this->find((int) $this->viewing);
        [$ok] = $this->run(fn () => match ($what) {
            'adjust' => $action->adjust(auth()->user(), $loan, $this->amount, $this->note),
            'reschedule' => $action->reschedule(auth()->user(), $loan, $this->installment),
            'cancel' => $action->cancel(auth()->user(), $loan),
            default => null,
        }, '', 'Updated.');
        $ok && $this->closeModal();
    }

    public function render(): View
    {
        $user = auth()->user();

        return view('modules.payroll.loans', [
            'page' => Loan::query()->whereIn('employee_id', Employee::query()->visibleTo($user)->select('hr_employees.id'))
                ->with('employee:id,display_name,employee_code')->withSum('entries', 'amount')->orderByRaw("status = 'active' desc")->orderByDesc('id')->paginate(20),
            'item' => $this->viewing ? $this->find($this->viewing) : null,
            'employees' => $this->issuing ? $this->employeeChoices() : [],
            'canManage' => $user->can('payroll.loans.manage'),
            'breadcrumbs' => $this->crumbs(['Advances & Loans' => null]),
        ])->title('Advances & Loans');
    }
}
