<?php

namespace App\Modules\Leave\Livewire;

use App\Modules\Core\Navigation\Breadcrumbs;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\Leave\Actions\ChangeLeaveStatus;
use App\Modules\Leave\Actions\SaveLeaveRequest;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Services\LeaveBalances;
use App\Modules\Leave\Services\LeaveSettings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/** Requests (open), Approvals (waiting) and History (decided) in one page. */
class Management extends Component
{
    use HandlesActions, WithFileUploads, WithPagination;

    private const TABS = [
        'requests' => ['Requests', ['draft', 'submitted', 'approved']],
        'approvals' => ['Approvals', ['submitted']],
        'history' => ['History', ['approved', 'rejected', 'withdrawn', 'cancelled']],
    ];

    #[Url]
    public string $tab = 'requests';

    #[Url(as: 'q')]
    public string $search = '';

    public bool $creating = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public $document = null;

    #[Locked]
    public ?int $viewing = null;

    public string $note = '';

    public function mount(): void
    {
        $this->allow();
    }

    private function allow(): void
    {
        abort_unless((bool) auth()->user()?->can('leave.requests.access'), 403);
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openNew(): void
    {
        $this->allow();
        $own = Employee::query()->where('user_id', auth()->id())->value('id');
        $this->form = ['employee_id' => (string) ($own ?? ''), 'leave_type_id' => '', 'from_date' => '', 'to_date' => '', 'half' => '', 'reason' => ''];
        $this->creating = true;
    }

    public function closeModal(): void
    {
        $this->reset('creating', 'form', 'document', 'viewing', 'note');
        $this->resetErrorBag();
    }

    public function save(SaveLeaveRequest $action, ChangeLeaveStatus $status, bool $submit = false): void
    {
        [$ok, $request] = $this->run(fn () => $action->execute(auth()->user(), $this->form, null, $this->document), 'form');
        if (! $ok) {
            return;
        }
        if ($submit) {
            [$submitted] = $this->run(fn () => $status->submit(auth()->user(), $request), 'form');
            if (! $submitted) {
                // The draft is kept; open it so the problem can be seen against it.
                $this->creating = false;
                $this->viewing = $request->id;

                return;
            }
        }
        $this->closeModal();
        $this->toast('success', $submit ? 'Leave request submitted.' : 'Leave request saved as a draft.');
    }

    private function find(int $id): LeaveRequest
    {
        $this->allow();

        return LeaveRequest::query()->visibleTo(auth()->user())->with(['employee', 'type', 'requester:id,name', 'reviewer:id,name'])->findOrFail($id);
    }

    public function view(int $id): void
    {
        $this->viewing = $this->find($id)->id;
        $this->reset('note');
        $this->resetErrorBag();
    }

    public function act(string $what, ChangeLeaveStatus $action): void
    {
        $request = $this->find((int) $this->viewing);
        [$ok] = $this->run(fn () => match ($what) {
            'submit' => $action->submit(auth()->user(), $request),
            'approve' => $action->approve(auth()->user(), $request, $this->note),
            'reject' => $action->reject(auth()->user(), $request, $this->note),
            'withdraw' => $action->withdraw(auth()->user(), $request),
            'cancel' => $action->cancel(auth()->user(), $request, $this->note),
            default => null,
        }, '', 'Leave request updated.');
        $ok && $this->closeModal();
    }

    public function render(LeaveBalances $balances, LeaveSettings $settings): View
    {
        $this->allow();
        $user = auth()->user();
        $tabs = collect(self::TABS)->filter(fn ($t, $key) => $key !== 'approvals' || $user->can('leave.requests.approve'));
        $active = $tabs->has($this->tab) ? $this->tab : 'requests';
        $term = trim($this->search);
        $item = $this->viewing ? $this->find($this->viewing) : null;
        $self = $user->can('leave.self.use') ? Employee::query()->where('user_id', $user->id)->first() : null;
        $choose = $user->can('leave.requests.create');

        return view('modules.leave.management', [
            'tabs' => $tabs->map(fn ($t) => $t[0])->all(),
            'active' => $active,
            'page' => LeaveRequest::query()->visibleTo($user)->whereIn('status', self::TABS[$active][1])
                ->when($term !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->search($term)->select('hr_employees.id')))
                ->with(['employee:id,display_name,employee_code', 'type:id,name'])->orderByDesc('from_date')->orderByDesc('id')->paginate(15),
            'item' => $item,
            'balance' => $item ? $balances->balance($item->employee_id, $item->leave_type_id, $settings->yearOf($item->from_date)) : null,
            'employees' => ! $this->creating ? [] : ($choose
                ? Employee::query()->visibleTo($user)->where('status', 'active')->orderBy('display_name')->limit(2000)->get()->mapWithKeys(fn ($e) => [$e->id => $e->label()])->all()
                : ($self ? [$self->id => $self->label()] : [])),
            'types' => $this->creating ? LeaveType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all() : [],
            'canCreate' => $choose || $self !== null,
            'can' => fn (string $ability) => $user->can("leave.requests.{$ability}"),
            'own' => fn (LeaveRequest $r) => $self !== null && $r->employee_id === $self->id,
            'breadcrumbs' => Breadcrumbs::for('hr-leave', ['Leave Management' => null]),
        ])->title('Leave Management');
    }
}
