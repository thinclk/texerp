<?php

namespace App\Modules\Core\Livewire\Permissions;

use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\PermissionCatalog;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Read-only roles x permissions overview. Editing happens on each role's page. */
#[Title('Role Permissions')]
class Overview extends Component
{
    public function mount(): void
    {
        abort_unless(auth()->user()->can('core.permissions.view'), 403);
    }

    public function render(): View
    {
        return view('modules.core.permissions.overview', [
            'roles' => Role::query()->with('permissions:id,name')->orderBy('name')->get(),
            'catalog' => PermissionCatalog::definitions(),
            'canViewRoles' => auth()->user()->can('core.roles.view'),
        ]);
    }
}
