<?php

namespace App\Modules\Overtime\Livewire;

use App\Modules\Core\Navigation\Breadcrumbs;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\Overtime\Actions\ChangeOvertimeStatus;
use App\Modules\Overtime\Actions\DetectOvertime;
use App\Modules\Overtime\Models\OvertimeClaim;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Management extends Component
{
    use HandlesActions, WithPagination;

    private const TABS = [
        'detected' => ['Detected', ['detected', 'reviewed']],
        'pending' => ['Pending Approval', ['submitted']],
        'approved' => ['Approved', ['approved']],
        'history' => ['History', ['approved', 'rejected', 'cancelled']],
    ];

    #[Url]
    public string $tab = 'detected';

    #[Url(as: 'q')]
    public string $search = '';

    public string $from = '';

    public string $to = '';

    /** @var list<string> */
    public array $selected = [];

    #[Locked]
    public ?int $viewing = null;

    public string $minutes = '';

    public string $reason = '';

    public function mount(): void
    {
        $this->allow();
        $this->from = today()->startOfMonth()->toDateString();
        $this->to = today()->toDateString();
    }

    private function allow(): void
    {
        abort_unless((bool) auth()->user()?->can('overtime.claims.view'), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'search'], true)) {
            $this->reset('selected');
            $this->resetPage();
        }
    }

    public function detect(DetectOvertime $action): void
    {
        [$ok, $counts] = $this->run(fn () => $action->execute(auth()->user(), $this->from, $this->to));
        $ok && $this->toast('success', "{$counts['created']} new and {$counts['updated']} updated claims.");
    }

    private function find(int $id): OvertimeClaim
    {
        $this->allow();

        return OvertimeClaim::query()->visibleTo(auth()->user())->with(['employee', 'record', 'events.user:id,name'])->findOrFail($id);
    }

    public function view(int $id): void
    {
        $claim = $this->find($id);
        $this->viewing = $claim->id;
        $this->minutes = (string) ($claim->approved_minutes ?? $claim->requested_minutes);
        $this->reason = '';
        $this->resetErrorBag();
    }

    public function closeModal(): void
    {
        $this->reset('viewing', 'minutes', 'reason');
        $this->resetErrorBag();
    }

    public function act(string $what, ChangeOvertimeStatus $action): void
    {
        $claim = $this->find((int) $this->viewing);
        [$ok] = $this->run(fn () => match ($what) {
            'review' => $action->review(auth()->user(), $claim, (int) $this->minutes, $this->reason),
            'submit' => $action->submit(auth()->user(), $claim),
            'approve' => $action->approve(auth()->user(), $claim, (int) $this->minutes, $this->reason),
            'reject' => $action->reject(auth()->user(), $claim, $this->reason),
            'cancel' => $action->cancel(auth()->user(), $claim, $this->reason),
            default => null,
        }, '', 'Overtime claim updated.');
        $ok && $this->closeModal();
    }

    /** Submits or approves the ticked claims one by one; each is checked like a single one. */
    public function bulk(string $what, ChangeOvertimeStatus $action): void
    {
        $this->allow();
        $done = $refused = 0;
        foreach (OvertimeClaim::query()->visibleTo(auth()->user())->whereIn('id', array_map(intval(...), $this->selected))->get() as $claim) {
            [$ok] = $this->run(fn () => match ($what) {
                'submit' => $action->submit(auth()->user(), $claim),
                'approve' => $action->approve(auth()->user(), $claim),
                default => null,
            });
            $ok ? $done++ : $refused++;
        }
        $this->resetErrorBag();
        $this->reset('selected');
        $this->toast($refused ? 'error' : 'success', "{$done} done".($refused ? ", {$refused} refused." : '.'));
    }

    public function render(): View
    {
        $this->allow();
        $user = auth()->user();
        $active = isset(self::TABS[$this->tab]) ? $this->tab : 'detected';
        $term = trim($this->search);

        return view('modules.overtime.management', [
            'tabs' => array_map(fn ($t) => $t[0], self::TABS),
            'active' => $active,
            'page' => OvertimeClaim::query()->visibleTo($user)->whereIn('status', self::TABS[$active][1])
                ->when($term !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->search($term)->select('hr_employees.id')))
                ->with('employee:id,display_name,employee_code')->orderByDesc('date')->orderByDesc('id')->paginate(25),
            'item' => $this->viewing ? $this->find($this->viewing) : null,
            'can' => fn (string $ability) => $user->can("overtime.claims.{$ability}"),
            'breadcrumbs' => Breadcrumbs::for('hr-leave', ['Overtime Management' => null]),
        ])->title('Overtime Management');
    }
}
