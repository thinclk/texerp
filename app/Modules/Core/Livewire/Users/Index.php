<?php

namespace App\Modules\Core\Livewire\Users;

use App\Models\User;
use App\Modules\Core\Actions\Users\ChangeUserStatus;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Livewire\Concerns\InteractsWithActions;
use App\Modules\Core\Models\Role;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Users')]
class Index extends Component
{
    use InteractsWithActions, WithPagination;

    public const SORTABLE = ['name', 'username', 'email', 'status', 'last_login_at', 'created_at'];

    public const COLUMNS = [
        'username' => 'Username',
        'email' => 'Email',
        'roles' => 'Roles',
        'status' => 'Status',
        'last_login_at' => 'Last login',
        'created_at' => 'Created',
    ];

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $role = '';

    #[Url]
    public string $sort = 'created_at';

    #[Url]
    public string $dir = 'desc';

    /** Visible optional columns (the name column is always shown). @var array<int, string> */
    public array $visible = ['username', 'email', 'roles', 'status', 'last_login_at', 'created_at'];

    #[Locked]
    public ?int $statusUserId = null;

    #[Locked]
    public ?string $statusTo = null;

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status', 'role'], true)) {
            $this->resetPage();
        }
    }

    public function sortBy(string $field): void
    {
        if (! in_array($field, self::SORTABLE, true)) {
            return;
        }
        $this->dir = $this->sort === $field && $this->dir === 'asc' ? 'desc' : 'asc';
        $this->sort = $field;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'role');
        $this->resetPage();
    }

    public function askStatus(int $userId, string $to): void
    {
        $this->statusUserId = $userId;
        $this->statusTo = UserStatus::from($to)->value;
    }

    public function closeModal(): void
    {
        $this->reset('statusUserId', 'statusTo');
    }

    public function applyStatus(ChangeUserStatus $action): void
    {
        $target = User::query()->findOrFail($this->statusUserId);
        $to = UserStatus::from($this->statusTo);

        [$ok] = $this->attempt(
            fn () => $action->execute(auth()->user(), $target, $to),
            "{$target->name} is now ".strtolower($to->label()).'.',
        );
        $this->closeModal();
    }

    public function render(): View
    {
        $users = User::query()
            ->with('roles:id,name')
            ->when($this->search !== '', function ($q) {
                $term = '%'.addcslashes(trim($this->search), '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('username', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when(UserStatus::tryFrom($this->status), fn ($q, $s) => $q->where('status', $s->value))
            ->when($this->role !== '', fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('roles.id', (int) $this->role)))
            ->orderBy(in_array($this->sort, self::SORTABLE, true) ? $this->sort : 'created_at', $this->dir === 'asc' ? 'asc' : 'desc')
            ->orderBy('id')
            ->paginate(15);

        return view('modules.core.users.index', [
            'users' => $users,
            'roles' => Role::query()->orderBy('name')->get(['id', 'name']),
            'statuses' => UserStatus::cases(),
            'columns' => self::COLUMNS,
            'statusUser' => $this->statusUserId ? User::find($this->statusUserId) : null,
        ]);
    }
}
