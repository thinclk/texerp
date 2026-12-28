<?php

namespace App\Modules\HR\Livewire\Employees;

use App\Modules\HR\Actions\SaveBanking;
use App\Modules\HR\Enums\PaymentMethod;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeBanking;
use App\Modules\HR\Models\EpfHistory;
use App\Modules\HR\Services\EmployeeAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Banking and statutory tab. Secret values are NEVER placed in component state: the inputs are write-only
 * (blank keeps the stored value) and the page shows masked values only. EPF is shown only with hr.epf.view.
 */
class BankingPanel extends Component
{
    use HandlesActions;

    #[Locked]
    public int $employeeId;

    public bool $editing = false;

    /** @var array<string, mixed> only non-secret values are prefilled */
    public array $form = [];

    public function mount(int $employeeId): void
    {
        $this->employeeId = $employeeId;
        $this->employee();
    }

    private function employee(): Employee
    {
        $employee = Employee::query()->findOrFail($this->employeeId);
        $user = auth()->user();
        $access = app(EmployeeAccess::class);
        abort_unless($access->can($user, 'hr.banking.view', $employee) || $access->can($user, 'hr.epf.view', $employee), 403);

        return $employee;
    }

    private function canBanking(Employee $e): bool
    {
        return app(EmployeeAccess::class)->can(auth()->user(), 'hr.banking.view', $e);
    }

    public function edit(): void
    {
        $e = $this->employee();
        abort_unless($this->canBanking($e) && auth()->user()->can('hr.banking.update'), 403);
        $b = $e->banking;
        $this->form = [
            'payment_method' => $b?->payment_method?->value ?? '', 'bank_name' => (string) $b?->bank_name, 'bank_branch' => (string) $b?->bank_branch,
            'account_holder_name' => (string) $b?->account_holder_name,
            'account_number' => '', 'iban' => '', 'etf_reference' => '', 'tax_id' => '', 'clear' => [],
        ];
        $this->resetErrorBag();
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->reset('editing', 'form');
    }

    public function save(SaveBanking $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->employee(), $this->form), 'form', 'Banking details saved.');
        $ok && $this->cancel();
    }

    public function render(): View
    {
        $e = $this->employee();
        $access = app(EmployeeAccess::class);
        $canBanking = $this->canBanking($e);
        $b = $canBanking ? $e->banking : null;
        $canEpf = $access->can(auth()->user(), 'hr.epf.view', $e);

        return view('modules.hr.employees.banking', [
            'canBanking' => $canBanking, 'canEpf' => $canEpf, 'canEdit' => $canBanking && auth()->user()->can('hr.banking.update'),
            'bank' => $b,
            'masked' => $b ? array_map(fn ($f) => EmployeeBanking::mask($b->{$f}), array_combine(SaveBanking::SECRET, SaveBanking::SECRET)) : [],
            'methods' => collect(PaymentMethod::cases())->mapWithKeys(fn ($m) => [$m->value => $m->label()])->all(),
            'epf' => $canEpf ? $e->epf : null,
            'epfHistory' => $canEpf ? EpfHistory::query()->with('recorder:id,name')->where('employee_id', $e->id)->latest('id')->limit(20)->get() : collect(),
        ]);
    }
}
