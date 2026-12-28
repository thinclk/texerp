<?php

namespace App\Modules\Core\Livewire\Roles;

use App\Models\User;
use App\Modules\Core\Actions\Roles\DeleteRole;
use App\Modules\Core\Actions\Roles\SyncRolePermissions;
use App\Modules\Core\Actions\Roles\UpdateRole;
use App\Modules\Core\Livewire\Concerns\InteractsWithActions;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Services\PrivilegeGuard;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\Core\Support\RoleRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Permission;

#[Title('Role')]
class Show extends Component
{
    use InteractsWithActions, WithPagination;

    #[Locked]
    public int $roleId;

    public string $tab = 'permissions';

    public string $name = '';

    public string $description = '';

    /** Permission names ticked in the matrix. @var array<int, string> */
    public array $selected = [];

    public bool $confirmingDelete = false;

    public function mount(Role $role): void
    {
        $this->authorize('view', $role);
        $this->roleId = $role->id;
        $this->name = $role->name;
        $this->description = (string) $role->description;
        $this->selected = $role->permissions()->pluck('name')->all();
    }

    private function role(): Role
    {
        return Role::query()->findOrFail($this->roleId);
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    /** Permission names the current user may tick in this role's matrix. @return array<int, string> */
    private function grantable(PrivilegeGuard $guard): array
    {
        $actor = auth()->user();

        return $guard->isSuperAdmin($actor) ? PermissionCatalog::names() : $guard->permissionsOf($actor)->all();
    }

    public function toggleModule(string $module, PrivilegeGuard $guard): void
    {
        $this->toggleGroup(PermissionCatalog::forModule($module), $guard);
    }

    public function toggleResource(string $module, string $resource, PrivilegeGuard $guard): void
    {
        $this->toggleGroup(array_values(array_filter(
            PermissionCatalog::names(), fn ($n) => str_starts_with($n, "$module.$resource."),
        )), $guard);
    }

    /** Select all in the group (limited to what the user can grant), or clear it if all are already selected. */
    private function toggleGroup(array $names, PrivilegeGuard $guard): void
    {
        $names = array_values(array_intersect($names, $this->grantable($guard)));
        $allOn = $names !== [] && count(array_diff($names, $this->selected)) === 0;

        $this->selected = $allOn
            ? array_values(array_diff($this->selected, $names))
            : array_values(array_unique([...$this->selected, ...$names]));
    }

    public function savePermissions(SyncRolePermissions $action): void
    {
        $this->attempt(fn () => $action->execute(auth()->user(), $this->role(), $this->selected), 'Permissions saved.');
        $this->selected = $this->role()->permissions()->pluck('name')->all();
    }

    public function saveDetails(UpdateRole $action): void
    {
        $role = $this->role();
        $this->validate(RoleRules::rules($role->id));

        [$ok] = $this->attempt(fn () => $action->execute(auth()->user(), $role, $this->name, $this->description ?: null), 'Role updated.');
        if (! $ok) {
            $this->name = $role->name;
        }
    }

    public function askDelete(): void
    {
        $this->confirmingDelete = true;
    }

    public function closeModal(): void
    {
        $this->confirmingDelete = false;
    }

    public function delete(DeleteRole $action): void
    {
        [$ok] = $this->attempt(fn () => $action->execute(auth()->user(), $this->role()));
        $this->closeModal();

        if ($ok) {
            session()->flash('success', 'Role deleted.');
            $this->redirectRoute('core.roles.index');
        }
    }

    public function render(PrivilegeGuard $guard): View
    {
        $role = $this->role();
        $actor = auth()->user();
        $existing = Permission::query()->where('guard_name', 'web')->pluck('name')->all();

        $users = $this->tab === 'users'
            ? User::query()->role($role->name)->orderBy('name')->paginate(10)
            : null;

        return view('modules.core.roles.show', [
            'role' => $role,
            'catalog' => PermissionCatalog::definitions(),
            'existing' => $existing,
            'grantable' => $this->grantable($guard),
            'canAssign' => $actor->can('assignPermissions', $role),
            'canUpdate' => $actor->can('update', $role),
            'canDelete' => $actor->can('delete', $role),
            'userCount' => User::query()->role($role->name)->count(),
            'users' => $users,
        ]);
    }
}
