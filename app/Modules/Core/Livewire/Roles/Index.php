<?php

namespace App\Modules\Core\Livewire\Roles;

use App\Modules\Core\Actions\Roles\CreateRole;
use App\Modules\Core\Livewire\Concerns\InteractsWithActions;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\RoleRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Roles')]
class Index extends Component
{
    use InteractsWithActions;

    public bool $creating = false;

    public string $name = '';

    public string $description = '';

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

    public function render(): View
    {
        return view('modules.core.roles.index', [
            'roles' => Role::query()->withCount(['permissions', 'users'])->orderBy('name')->get(),
        ]);
    }
}
