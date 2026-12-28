<?php

namespace App\Modules\Organisation\Livewire;

use App\Models\User;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\Core\Models\Role;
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
    use HasFilterBuilder, WithPagination;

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

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
    }

    /** @return array<string, array<string, mixed>> */
    protected function filterFields(): array
    {
        return [
            'name' => ['label' => 'Name', 'type' => 'text', 'column' => 'users.name'],
            'username' => ['label' => 'Username', 'type' => 'text', 'column' => 'users.username'],
            'status' => ['label' => 'Account status', 'type' => 'select', 'column' => 'users.status', 'options' => collect(UserStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()],
            'role' => ['label' => 'Role', 'type' => 'select', 'options' => Role::query()->orderBy('name')->pluck('name', 'id')->all(),
                'apply' => fn ($q, string $v) => $q->whereHas('roles', fn ($r) => $r->where('roles.id', (int) $v))],
            'access' => ['label' => 'Access', 'type' => 'select', 'options' => ['restricted' => 'Restricted to some divisions or departments', 'unrestricted' => 'Unrestricted'],
                'apply' => fn ($q, string $v) => $v === 'restricted'
                    ? $q->whereIn('users.id', UserAccessScope::query()->where('division_mode', 'restricted')->orWhere('department_mode', 'restricted')->select('user_id'))
                    : $q->whereNotIn('users.id', UserAccessScope::query()->where('division_mode', 'restricted')->orWhere('department_mode', 'restricted')->select('user_id'))],
        ];
    }

    public function render(AccessScope $scope): View
    {
        $users = User::query()->with('roles:id,name')
            ->when($this->search !== '', function ($q) {
                $term = '%'.addcslashes(trim($this->search), '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('username', 'like', $term));
            })
            ->tap(fn ($q) => $this->applyFilterBuilder($q))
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

        return view('modules.organisation.access-index', ['users' => $users, 'summaries' => $summaries, 'hasScopes' => UserAccessScope::query()->exists(), 'builder' => $this->filterBuilderData()]);
    }
}
