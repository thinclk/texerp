<?php

namespace App\Modules\Core\Livewire\Audit;

use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\Core\Models\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Activity Log')]
class Index extends Component
{
    use HasFilterBuilder, WithPagination;

    #[Url]
    public int $perPage = 25;

    public function updatedPerPage(): void
    {
        if (! in_array($this->perPage, [10, 15, 25, 50, 100], true)) {
            $this->perPage = 25;
        }
        $this->resetPage();
    }

    #[Url(as: 'q')]
    public string $search = '';

    #[Locked]
    public ?int $viewing = null;

    public function mount(): void
    {
        $this->authorize('viewAny', AuditLog::class);
    }

    public function updating(string $property): void
    {
        if ($property === 'search') {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
    }

    /** @return array<string, array<string, mixed>> */
    protected function filterFields(): array
    {
        $events = $this->visible(AuditLog::query())->distinct()->orderBy('event')->pluck('event');

        return [
            'event' => ['label' => 'Event', 'type' => 'select', 'column' => 'event', 'options' => $events->mapWithKeys(fn ($e) => [$e => $e])->all()],
            'person' => ['label' => 'Done by', 'type' => 'text', 'apply' => fn ($q, string $v, string $op) => $q->whereHas('user', fn ($u) => $op === 'equals'
                ? $u->where('username', $v)->orWhere('name', $v)
                : $u->where('name', 'like', '%'.addcslashes($v, '%_\\').'%')->orWhere('username', 'like', '%'.addcslashes($v, '%_\\').'%'))],
            'record' => ['label' => 'Record', 'type' => 'text', 'column' => 'entity_label'],
            'type' => ['label' => 'Record type', 'type' => 'text', 'column' => 'entity_type'],
            'ip' => ['label' => 'IP address', 'type' => 'text', 'column' => 'ip_address'],
            'when' => ['label' => 'Date', 'type' => 'date', 'column' => 'created_at'],
        ];
    }

    public function view(int $id): void
    {
        $this->authorize('viewAny', AuditLog::class);
        $this->viewing = $id;
    }

    public function closeModal(): void
    {
        $this->viewing = null;
    }

    /**
     * HR events name employees and describe their employment, so the global log shows them only to people who may see
     * every employee (HR permission and no division/department restriction). Everyone else sees them on the employee's
     * own record (which is scope-checked), never here.
     */
    private function visible(Builder $query): Builder
    {
        return Gate::allows('hr.audit.view') ? $query : $query->where('event', 'not like', 'hr.%')->where('event', 'not like', 'attendance.%');
    }

    public function render(): View
    {
        $this->authorize('viewAny', AuditLog::class);

        $visible = fn () => $this->visible(AuditLog::query());
        $logs = $visible()->with('user:id,name,username')
            ->when($this->search !== '', function ($q) {
                $term = '%'.addcslashes(trim($this->search), '%_\\').'%';
                $q->where(fn ($w) => $w->where('entity_label', 'like', $term)->orWhere('event', 'like', $term)
                    ->orWhere('entity_id', trim($this->search))->orWhere('ip_address', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('username', 'like', $term)));
            })
            ->tap(fn ($q) => $this->applyFilterBuilder($q))
            ->latest('id')
            ->paginate($this->perPage);

        return view('modules.core.audit.index', [
            'logs' => $logs,
            'builder' => $this->filterBuilderData(),
            'entry' => $this->viewing ? $visible()->with('user:id,name,username')->find($this->viewing) : null,
        ]);
    }
}
