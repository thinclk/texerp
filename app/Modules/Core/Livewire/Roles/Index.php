<?php

namespace App\Modules\Core\Livewire\Roles;

use App\Modules\Core\Actions\Roles\CreateRole;
use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\Core\Livewire\Concerns\InteractsWithActions;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\RoleRules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Roles')]
class Index extends Component
{
    use HasFilterBuilder, InteractsWithActions, WithPagination;

    #[Url]
    public int $perPage = 15;

    public function updatedPerPage(): void
    {
        if (! in_array($this->perPage, [10, 15, 25, 50, 100], true)) {
            $this->perPage = 15;
        }
        $this->resetPage();
    }

    public bool $creating = false;

    public string $name = '';

    public string $description = '';

    #[Url(as: 'q')]
    public string $search = '';

    public function updating(string $property): void
    {
        $property === 'search' && $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
    }

    /** @return array<string, array<string, mixed>> */
    protected function filterFields(): array
    {
        return [
            'name' => ['label' => 'Name', 'type' => 'text', 'column' => 'roles.name'],
            'description' => ['label' => 'Description', 'type' => 'text', 'column' => 'roles.description'],
            'protected' => ['label' => 'Protected role', 'type' => 'select', 'options' => ['yes' => 'Yes', 'no' => 'No'], 'apply' => fn ($q, string $v) => $q->where('roles.is_protected', $v === 'yes')],
        ];
    }

    public function mount(): void
    {
        $this->authorize('viewAny', Role::class);
    }

    public function openCreate(): void
    {
        $this->authorize('create', Role::class);
        $this->reset('name', 'description');
        $this->resetErrorBag();
        $this->creating = true;
    }

    public function closeModal(): void
    {
        $this->creating = false;
    }

    public function create(CreateRole $action): void
    {
        $this->validate(RoleRules::rules());

        [$ok, $role] = $this->attempt(fn () => $action->execute(auth()->user(), $this->name, $this->description ?: null));

        if ($ok) {
            session()->flash('success', 'Role created. It has no permissions yet.');
            $this->redirectRoute('core.roles.show', $role);
        }
    }

    private function rolesQuery(): Builder
    {
        $query = Role::query()->withCount(['permissions', 'users']);
        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($w) => $w->where('roles.name', 'like', $like)->orWhere('roles.description', 'like', $like));
        }

        return $this->applyFilterBuilder($query);
    }

    public function render(): View
    {
        return view('modules.core.roles.index', [
            'roles' => $this->rolesQuery()->orderBy('name')->paginate($this->perPage),
            'builder' => $this->filterBuilderData(),
        ]);
    }
}
