<?php

namespace App\Modules\Leave\Livewire;

use App\Modules\Core\Navigation\Breadcrumbs;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\Leave\Actions\ManageLeaveBalances;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveTransaction;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Services\LeaveSettings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Month calendar of leave, and the balances with their history. */
class Balances extends Component
{
    use HandlesActions, WithPagination;

    #[Url]
    public string $tab = 'balances';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $month = '';

    #[Url]
    public int $year = 0;

    public bool $recording = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public string $bulkType = '';

    #[Locked]
    public ?int $history = null;

    public function mount(LeaveSettings $settings): void
    {
        $this->allow('leave.balances.view');
        $this->year = $this->year ?: $settings->yearOf(today());
        $this->month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month) ? $this->month : today()->format('Y-m');
    }

    private function allow(string $permission): void
    {
        abort_unless((bool) auth()->user()?->can($permission), 403);
    }

    public function updated(string $property): void
    {
        in_array($property, ['search', 'tab', 'year'], true) && $this->resetPage();
    }

    public function openEntry(?int $employeeId = null): void
    {
        $this->allow('leave.balances.manage');
        $this->form = ['employee_id' => (string) ($employeeId ?? ''), 'leave_type_id' => '', 'leave_year' => $this->year, 'entry_type' => 'allocation', 'days' => '', 'note' => ''];
        $this->recording = true;
    }

    public function closeModal(): void
    {
        $this->reset('recording', 'form', 'history');
        $this->resetErrorBag();
    }

    public function save(ManageLeaveBalances $action): void
    {
        [$ok] = $this->run(fn () => $action->record(auth()->user(), $this->form), 'form', 'Balance entry recorded.');
        $ok && $this->closeModal();
    }

    public function bulk(string $what, ManageLeaveBalances $action): void
    {
        $this->allow('leave.balances.manage');
        if (! $this->bulkType) {
            $this->toast('error', 'Choose a leave type first.');

            return;
        }
        [$ok, $count] = $this->run(fn () => match ($what) {
            'grant' => $action->grant(auth()->user(), (int) $this->bulkType, $this->year),
            'close' => $action->closeYear(auth()->user(), (int) $this->bulkType, $this->year),
            'expire' => $action->expireCarried(auth()->user(), (int) $this->bulkType, $this->year),
        });
        if ($ok) {
            $this->toast('success', $count.' '.($what === 'grant' ? 'entries added.' : 'employees updated.'));
        } else {
            foreach ($this->getErrorBag()->all() as $message) {
                $this->toast('error', $message);
            }
        }
    }

    public function showHistory(int $employeeId): void
    {
        $this->allow('leave.balances.view');
        Employee::query()->visibleTo(auth()->user())->findOrFail($employeeId);
        $this->history = $employeeId;
    }

    public function render(LeaveSettings $settings): View
    {
        $this->allow('leave.balances.view');
        $user = auth()->user();
        $types = LeaveType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
        $employees = fn () => Employee::query()->visibleTo($user)->where('status', 'active')
            ->when(trim($this->search) !== '', fn ($q) => $q->search(trim($this->search)))->orderBy('display_name');
        $data = ['types' => $types, 'canManage' => $user->can('leave.balances.manage'), 'page' => null, 'balances' => [], 'entries' => collect(), 'calendar' => [], 'days' => [],
            'choices' => $this->recording ? $employees()->limit(2000)->get()->mapWithKeys(fn ($e) => [$e->id => $e->label()])->all() : [],
            'yearBounds' => $settings->bounds($this->year ?: $settings->yearOf(today())),
            'breadcrumbs' => Breadcrumbs::for('hr-leave', ['Leave Calendar & Balances' => null])];

        if ($this->tab === 'calendar') {
            $start = CarbonImmutable::parse((preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month) ? $this->month : today()->format('Y-m')).'-01');
            $requests = LeaveRequest::query()->whereIn('employee_id', $employees()->select('hr_employees.id'))->whereIn('status', ['approved', 'submitted'])
                ->whereDate('from_date', '<=', $start->endOfMonth())->whereDate('to_date', '>=', $start)
                ->with(['employee:id,display_name,employee_code', 'type:id,code,name', 'leaveDays'])->get();
            foreach ($requests as $r) {
                $data['calendar'][$r->employee_id]['name'] = $r->employee->display_name;
                // Approved leave shows its counted days; a pending request shows its whole period.
                $dates = $r->status === 'approved' ? $r->leaveDays->map(fn ($d) => $d->date->toDateString())
                    : collect(range(0, (int) $r->from_date->diffInDays($r->to_date)))->map(fn ($i) => $r->from_date->copy()->addDays($i)->toDateString());
                foreach ($dates as $date) {
                    $data['calendar'][$r->employee_id]['days'][$date] = ['code' => $r->type->code, 'title' => $r->type->name.' · '.LeaveRequest::STATUSES[$r->status], 'approved' => $r->status === 'approved'];
                }
            }
            uasort($data['calendar'], fn ($a, $b) => $a['name'] <=> $b['name']);
            for ($d = $start; $d <= $start->endOfMonth(); $d = $d->addDay()) {
                $data['days'][] = $d;
            }
        } else {
            $data['page'] = $employees()->paginate(15);
            $data['balances'] = LeaveTransaction::query()->where('leave_year', $this->year)->whereIn('employee_id', $data['page']->pluck('id'))
                ->selectRaw('employee_id, leave_type_id, sum(days) as balance')->groupBy('employee_id', 'leave_type_id')->get()
                ->groupBy('employee_id')->map(fn ($g) => $g->pluck('balance', 'leave_type_id'))->all();
            if ($this->history) {
                $data['entries'] = LeaveTransaction::query()->where('employee_id', $this->history)->where('leave_year', $this->year)
                    ->whereIn('employee_id', Employee::query()->visibleTo($user)->select('hr_employees.id'))->with('type:id,name')->orderByDesc('id')->limit(100)->get();
            }
        }

        return view('modules.leave.balances', $data)->title('Leave Calendar & Balances');
    }
}
