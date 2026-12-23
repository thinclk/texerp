<?php

namespace App\Modules\Core\Livewire\Audit;

use App\Modules\Core\Models\AuditLog;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Activity Log')]
class Index extends Component
{
    use WithPagination;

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

    #[Url]
    public string $event = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Locked]
    public ?int $viewing = null;

    public function mount(): void
    {
        $this->authorize('viewAny', AuditLog::class);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'event', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'event', 'from', 'to');
        $this->resetPage();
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

    public function render(): View
    {
        $this->authorize('viewAny', AuditLog::class);

        $logs = AuditLog::query()->with('user:id,name,username')
            ->when($this->search !== '', function ($q) {
                $term = '%'.addcslashes(trim($this->search), '%_\\').'%';
                $q->where(fn ($w) => $w->where('entity_label', 'like', $term)->orWhere('event', 'like', $term)
                    ->orWhere('entity_id', trim($this->search))->orWhere('ip_address', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('username', 'like', $term)));
            })
            ->when($this->event !== '', fn ($q) => $q->where('event', $this->event))
            ->when($this->from !== '', fn ($q) => $q->where('created_at', '>=', $this->from.' 00:00:00'))
            ->when($this->to !== '', fn ($q) => $q->where('created_at', '<=', $this->to.' 23:59:59'))
            ->latest('id')
            ->paginate($this->perPage);

        return view('modules.core.audit.index', [
            'logs' => $logs,
            'events' => AuditLog::query()->distinct()->orderBy('event')->pluck('event'),
            'entry' => $this->viewing ? AuditLog::query()->with('user:id,name,username')->find($this->viewing) : null,
        ]);
    }
}
