<?php

namespace App\Modules\Organisation\Livewire;

use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\Core\Livewire\Concerns\InteractsWithActions;
use App\Modules\Organisation\Actions\SetFinancialYearState;
use App\Modules\Organisation\Actions\SetMasterActive;
use App\Modules\Organisation\Masters\Master;
use App\Modules\Organisation\Masters\Masters;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Generic list page for any Organisation master (see Masters\Master). Thin: queries, selection and
 * toolbar state only; every change goes through the Actions.
 */
class MasterIndex extends Component
{
    use HasFilterBuilder, InteractsWithActions, WithPagination;

    #[Locked]
    public string $master = '';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $sort = '';

    #[Url]
    public string $dir = 'asc';

    /** list | tree (tree only for hierarchical masters) */
    #[Url]
    public string $view = 'list';

    #[Url]
    public int $perPage = 15;

    /** @var array<int, string> */
    public array $selected = [];

    public bool $selectPage = false;

    #[Locked]
    public ?string $bulk = null;

    public function mount(string $master): void
    {
        $this->master = $master;
        $this->authorize('viewAny', $this->definition()::model());
    }

    /** @return class-string<Master> */
    private function definition(): string
    {
        return Masters::get($this->master);
    }

    public function updating(string $property): void
    {
        if ($property === 'search' || str_starts_with($property, 'filter')) {
            $this->resetPage();
            $this->clearSelection();
        }
    }

    public function updatedPerPage(): void
    {
        if (! in_array($this->perPage, [10, 15, 25, 50, 100], true)) {
            $this->perPage = 15;
        }
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedView(): void
    {
        $this->view = $this->view === 'tree' && $this->definition()::hierarchical() ? 'tree' : 'list';
        $this->clearSelection();
    }

    public function sortBy(string $column): void
    {
        $allowed = collect($this->definition()::columns())->pluck('sort')->filter()->all();
        if (! in_array($column, $allowed, true)) {
            return;
        }
        $this->dir = $this->sort === $column && $this->dir === 'asc' ? 'desc' : 'asc';
        $this->sort = $column;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedSelectPage(bool $on): void
    {
        $this->selected = $on
            ? $this->query()->forPage($this->getPage(), $this->perPage)->pluck($this->table().'.id')->map(fn ($id) => (string) $id)->all()
            : [];
    }

    public function updatedSelected(): void
    {
        $this->selectPage = false;
    }

    public function clearSelection(): void
    {
        $this->reset('selected', 'selectPage', 'bulk');
    }

    public function askBulk(string $action): void
    {
        $this->bulk = in_array($action, array_keys($this->bulkActions()), true) ? $action : null;
    }

    public function clearBulk(): void
    {
        $this->reset('bulk');
    }

    /** Applies the chosen action to each ticked record through the normal Actions (policy, rules, audit per record). */
    public function applyBulk(SetMasterActive $active, SetFinancialYearState $years): void
    {
        if (! $this->bulk) {
            return;
        }
        $definition = $this->definition();
        $model = $definition::model();
        $done = 0;
        $skipped = [];

        foreach ($model::query()->whereIn('id', array_map('intval', $this->selected))->get() as $record) {
            [$ok] = $this->attempt(fn () => match ($this->bulk) {
                'activate' => $active->execute(auth()->user(), $record, true),
                'deactivate' => $active->execute(auth()->user(), $record, false),
                'close' => $years->close(auth()->user(), $record),
                'reopen' => $years->reopen(auth()->user(), $record),
            });
            $ok ? $done++ : $skipped[] = $record->label();
        }

        $label = $this->bulkActions()[$this->bulk] ?? 'Updated';
        $this->clearSelection();
        $this->toast($skipped === [] ? 'success' : 'warning', "{$label}: {$done} record(s)".($skipped === [] ? '.' : '; not changed: '.implode(', ', array_slice($skipped, 0, 5)).'.'));
    }

    /** @return array<string, string> */
    private function bulkActions(): array
    {
        return $this->definition()::hasActiveFlag()
            ? ['activate' => 'Activate', 'deactivate' => 'Deactivate']
            : ['close' => 'Close', 'reopen' => 'Reopen'];
    }

    /** @return array<string, array<string, mixed>> */
    protected function filterFields(): array
    {
        $definition = $this->definition();
        $fields = [];
        foreach ($definition::filters() as $name => $f) {
            $fields[$name] = ['label' => ucfirst(rtrim(preg_replace('/^All /i', '', $f['label']), 's')) ?: $f['label'], 'type' => 'select', 'options' => $f['options'], 'column' => $f['column']];
        }
        if ($definition::hasActiveFlag()) {
            $fields['status'] = ['label' => 'Status', 'type' => 'select', 'options' => ['active' => 'Active', 'inactive' => 'Inactive'], 'apply' => fn ($q, string $v) => $q->where($this->table().'.is_active', $v === 'active')];
        }
        foreach (['code' => 'Code', 'name' => 'Name'] as $column => $label) {
            if (in_array($column, $definition::searchColumns(), true)) {
                $fields[$column] = ['label' => $label, 'type' => 'text', 'column' => $this->table().'.'.$column];
            }
        }

        return $fields;
    }

    private function table(): string
    {
        return (new ($this->definition()::model()))->getTable();
    }

    private function query(): Builder
    {
        $definition = $this->definition();
        $query = $definition::scoped($definition::model()::query()->with($definition::with()), auth()->user());

        if ($this->search !== '') {
            $term = '%'.addcslashes(trim($this->search), '%_\\').'%';
            $query->where(function ($w) use ($definition, $term) {
                foreach ($definition::searchColumns() as $column) {
                    $w->orWhere($column, 'like', $term);
                }
            });
        }
        $this->applyFilterBuilder($query);

        $sortable = collect($definition::columns())->pluck('sort')->filter()->all();
        $first = $sortable[0] ?? 'id';
        $query->orderBy(in_array($this->sort, $sortable, true) ? $this->sort : $first, $this->dir === 'desc' ? 'desc' : 'asc')->orderBy($this->table().'.id');

        return $query;
    }

    public function render(): View
    {
        $definition = $this->definition();
        $tree = $definition::hierarchical() && $this->view === 'tree';

        if ($tree) {
            $all = $this->query()->get();
            $rows = $definition::model()::asTree($all);
            $page = null;
            $total = $all->count();
        } else {
            $page = $this->query()->paginate($this->perPage);
            $rows = $page->getCollection()->map(fn ($r) => ['row' => $r, 'depth' => 0])->all();
            $total = $page->total();
        }

        $user = auth()->user();
        $modelClass = $definition::model();

        return view('modules.organisation.master-index', [
            'm' => $definition,
            'rows' => $rows,
            'page' => $page,
            'total' => $total,
            'tree' => $tree,
            'bulkActions' => $this->bulkActions(),
            'bulkLabel' => $this->bulk ? ($this->bulkActions()[$this->bulk] ?? null) : null,
            'canCreate' => $user->can('create', $modelClass),
            'builder' => $this->filterBuilderData(),
            'showRoute' => fn ($record) => $this->definition()::route('show', $record->id),
        ])->title($definition::title());
    }
}
