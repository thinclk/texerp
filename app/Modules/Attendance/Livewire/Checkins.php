<?php

namespace App\Modules\Attendance\Livewire;

use App\Modules\Attendance\Actions\CreateManualPunch;
use App\Modules\Attendance\Actions\RematchPunches;
use App\Modules\Attendance\Actions\SetPunchExclusion;
use App\Modules\Attendance\Livewire\Concerns\AttendancePage;
use App\Modules\Attendance\Models\Device;
use App\Modules\Attendance\Models\Punch;
use App\Modules\Attendance\Services\AttendanceAccess;
use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Support\PickLists;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Raw check-ins: matched ones of employees in scope; unmatched and invalid ones only with dedicated access. */
class Checkins extends Component
{
    use AttendancePage, HasFilterBuilder, WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public int $perPage = 25;

    public bool $creating = false;

    /** @var array<string, string> */
    public array $form = [];

    #[Locked]
    public ?int $excluding = null;

    public string $reason = '';

    public function mount(): void
    {
        $this->allow('attendance.checkins.view');
    }

    public function updating(string $property): void
    {
        $property === 'search' && $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = $this->cleanPerPage($this->perPage, 25);
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
    }

    public function openNew(): void
    {
        $this->allow('attendance.checkins.manual');
        $this->form = ['employee_id' => '', 'occurred_at' => '', 'punch_type' => 'in', 'reason' => '', 'notes' => ''];
        $this->creating = true;
    }

    public function closeModal(): void
    {
        $this->reset('creating', 'form', 'excluding', 'reason');
        $this->resetErrorBag();
    }

    public function save(CreateManualPunch $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->form), 'form', 'Manual check-in added. Process the date to apply it.');
        $ok && $this->closeModal();
    }

    public function askExclude(int $id): void
    {
        $this->allow('attendance.checkins.exclude');
        $this->excluding = $this->find($id)->id;
    }

    public function exclude(SetPunchExclusion $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->find((int) $this->excluding), true, $this->reason), '', 'Excluded from processing.');
        $ok && $this->closeModal();
    }

    public function restore(int $id, SetPunchExclusion $action): void
    {
        $this->run(fn () => $action->execute(auth()->user(), $this->find($id), false), '', 'Restored.');
    }

    public function rematch(RematchPunches $action): void
    {
        [$ok, $count] = $this->run(fn () => $action->execute(auth()->user()));
        $ok && $this->toast('success', "Matched {$count} check-in(s).");
    }

    private function visible(): Builder
    {
        $user = auth()->user();
        $unmatched = app(AttendanceAccess::class)->seesUnmatched($user);

        return Punch::query()->where(function (Builder $q) use ($user, $unmatched) {
            $q->whereIn('employee_id', Employee::query()->visibleTo($user)->select('hr_employees.id'));
            $unmatched && $q->orWhereNull('employee_id');
        });
    }

    private function find(int $id): Punch
    {
        $this->allow('attendance.checkins.view');

        return $this->visible()->findOrFail($id);
    }

    protected function filterFields(): array
    {
        return [
            'status' => ['label' => 'Processing status', 'type' => 'select', 'column' => 'status', 'options' => Punch::STATUSES],
            'source' => ['label' => 'Source', 'type' => 'select', 'column' => 'source_type', 'options' => Punch::SOURCES],
            'device' => ['label' => 'Device', 'type' => 'select', 'column' => 'attendance_device_id', 'options' => Device::query()->orderBy('name')->pluck('name', 'id')->all()],
            'type' => ['label' => 'Punch type', 'type' => 'select', 'column' => 'punch_type', 'options' => Punch::TYPES],
            'date' => ['label' => 'Date', 'type' => 'date', 'column' => 'occurred_at'],
            'identifier' => ['label' => 'Device identifier', 'type' => 'text', 'column' => 'external_identifier'],
        ];
    }

    public function render(): View
    {
        $this->allow('attendance.checkins.view');
        $user = auth()->user();
        $term = trim($this->search);
        $page = $this->visible()->with(['employee:id,display_name,employee_code', 'device:id,name', 'creator:id,name'])
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->whereIn('employee_id', Employee::query()->search($term)->select('hr_employees.id'))->orWhere('external_identifier', $term)))
            ->tap(fn ($q) => $this->applyFilterBuilder($q))
            ->orderByDesc('occurred_at')->orderByDesc('id')->paginate($this->perPage);

        return view('modules.attendance.checkins', [
            'page' => $page,
            'builder' => $this->filterBuilderData(),
            'canManual' => $user->can('attendance.checkins.manual'),
            'canImport' => $user->can('attendance.checkins.import'),
            'canExclude' => $user->can('attendance.checkins.exclude'),
            'canRematch' => app(AttendanceAccess::class)->seesUnmatched($user),
            'employees' => $this->creating ? PickLists::managers($user) : [],
            'breadcrumbs' => $this->breadcrumbs('Employee Check-ins'),
        ])->title('Employee Check-ins');
    }
}
