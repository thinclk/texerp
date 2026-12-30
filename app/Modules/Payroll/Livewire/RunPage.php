<?php

namespace App\Modules\Payroll\Livewire;

use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Services\AccessScope;
use App\Modules\Payroll\Actions\ChangePayrollRun;
use App\Modules\Payroll\Actions\GeneratePayroll;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Models\Slip;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class RunPage extends PayrollPage
{
    protected const PERMISSION = 'payroll.runs.view';

    #[Locked]
    public int $runId = 0;

    #[Locked]
    public ?int $viewing = null;

    public string $reference = '';

    public string $reason = '';

    /** @var list<string> */
    public array $selected = [];

    /** @var array<int, string> */
    public array $allocation = [];

    public function mount(int $run): void
    {
        $this->runId = $run;
        $this->record();
    }

    private function record(): PayrollRun
    {
        $user = auth()->user();
        $run = PayrollRun::query()->with(['division:id,name', 'creator:id,name'])->findOrFail($this->runId);
        abort_unless($run->created_by === $user->id || Slip::query()->visibleTo($user)->where('run_id', $run->id)->exists(), 404);

        return $run;
    }

    private function slip(int $id): Slip
    {
        return Slip::query()->visibleTo(auth()->user())->where('run_id', $this->runId)->with(['lines', 'allocations', 'employee'])->findOrFail($id);
    }

    public function view(int $id): void
    {
        $slip = $this->slip($id);
        $this->viewing = $slip->id;
        $this->allocation = $slip->allocations->pluck('percent', 'division_id')->map(fn ($p) => (string) (float) $p)->all();
        $this->resetErrorBag();
    }

    public function closeModal(): void
    {
        $this->reset('viewing', 'allocation');
        $this->resetErrorBag();
    }

    public function regenerate(GeneratePayroll $action): void
    {
        $run = $this->record();
        [$ok, $result] = $this->run(fn () => $action->execute(auth()->user(), $run->period_end->format('Y-m'), $run->division_id));
        $ok && $this->toast('success', "{$result['slips']} slip(s) recalculated.");
    }

    public function finalise(ChangePayrollRun $action): void
    {
        $this->run(fn () => $action->finalise(auth()->user(), $this->record()), '', 'Payroll finalised.');
    }

    public function reverse(ChangePayrollRun $action): void
    {
        [$ok] = $this->run(fn () => $action->reverse(auth()->user(), $this->record(), $this->reason), '', 'Payroll reversed.');
        $ok && $this->reset('reason');
    }

    public function pay(ChangePayrollRun $action): void
    {
        [$ok, $count] = $this->run(fn () => $action->markPaid(auth()->user(), array_map(intval(...), $this->selected), $this->reference));
        if ($ok) {
            $this->toast('success', "Payment recorded on {$count} slip(s).");
            $this->reset('selected', 'reference');
        }
    }

    public function remove(int $id, ChangePayrollRun $action): void
    {
        [$ok] = $this->run(fn () => $action->removeSlip(auth()->user(), $this->slip($id)), '', 'Slip removed from the draft.');
        $ok && $this->closeModal();
    }

    public function saveAllocation(ChangePayrollRun $action): void
    {
        $this->run(fn () => $action->allocate(auth()->user(), $this->slip((int) $this->viewing), $this->allocation), '', 'Cost allocation saved.');
    }

    public function render(): View
    {
        $user = auth()->user();
        $run = $this->record();
        $query = fn () => Slip::query()->visibleTo($user)->where('run_id', $run->id);
        $scope = app(AccessScope::class);
        $all = $query()->get(['id', 'gross', 'net', 'employer', 'blockers']);

        return view('modules.payroll.run', [
            'run' => $run,
            'page' => $query()->with('employee:id,display_name,employee_code')->orderByRaw('json_length(blockers) desc')->orderBy('employee_id')->paginate(25),
            'totals' => ['Slips' => $all->count(), 'Blocked' => $all->filter(fn ($s) => $s->blockers)->count(),
                'Gross' => number_format((float) $all->sum('gross'), 2), 'Net pay' => number_format((float) $all->sum('net'), 2), 'Employer contributions' => number_format((float) $all->sum('employer'), 2)],
            'item' => $this->viewing ? $this->slip($this->viewing) : null,
            'divisions' => BusinessDivision::query()->orderBy('name')->get(['id', 'name'])->filter(fn ($d) => $scope->allowsDivision($user, $d->id))->pluck('name', 'id')->all(),
            'can' => fn (string $ability) => $user->can("payroll.runs.{$ability}"),
            'breadcrumbs' => $this->crumbs(['Payroll Processing' => route('payroll.runs.index'), $run->label() => null]),
        ])->title('Payroll '.$run->label());
    }
}
