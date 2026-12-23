<?php

namespace App\Modules\Organisation\Livewire;

use App\Models\User;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\UserAccessScope;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Overview of every user's organisation access; editing happens on the user's own page. */
#[Title('User Access')]
class AccessIndex extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public int $perPage = 15;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('org.access-scopes.manage'), 403);
    }

    public function updating(string $property): void
    {
        if ($property === 'search' || $property === 'perPage') {
            $this->resetPage();
        }
    }

    public function render(AccessScope $scope): View
    {
        $users = User::query()->with('roles:id,name')
            ->when($this->search !== '', function ($q) {
                $term = '%'.addcslashes(trim($this->search), '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('username', 'like', $term));
            })
            ->orderBy('name')->orderBy('id')->paginate(in_array($this->perPage, [10, 15, 25, 50, 100], true) ? $this->perPage : 15);

        $divisionNames = BusinessDivision::query()->pluck('name', 'id');
        $departmentNames = Department::query()->pluck('name', 'id');

        $summaries = $users->getCollection()->mapWithKeys(function (User $user) use ($scope, $divisionNames) {
            $d = $scope->divisionIds($user);
            $p = $scope->departmentIds($user);

            return [$user->id => [
                'divisions' => $d === null ? 'All divisions' : ($d === [] ? 'None' : collect($d)->map(fn ($id) => $divisionNames[$id] ?? '?')->implode(', ')),
                'departments' => $p === null ? 'All departments' : ($p === [] ? 'None' : count($p).' selected'),
                'restricted' => $d !== null || $p !== null,
                'super' => $user->isSuperAdmin(),
            ]];
        });

        return view('modules.organisation.access-index', ['users' => $users, 'summaries' => $summaries, 'hasScopes' => UserAccessScope::query()->exists()]);
    }
}
