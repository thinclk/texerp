<?php

namespace App\Modules\Core\Livewire\Users;

use App\Models\User;
use App\Modules\Core\Actions\Users\ChangeUserStatus;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Livewire\Concerns\HasFilterBuilder;
use App\Modules\Core\Livewire\Concerns\InteractsWithActions;
use App\Modules\Core\Models\Role;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Users')]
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
        $this->clearSelection();
    }

    public const SORTABLE = ['name', 'username', 'email', 'status', 'last_login_at', 'created_at'];

    public const PER_PAGE = 15;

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
    public string $sort = 'created_at';

    #[Url]
    public string $dir = 'desc';

    /** Visible optional columns (the name column is always shown). @var array<int, string> */
    public array $visible = ['username', 'email', 'roles', 'status', 'last_login_at', 'created_at'];

    #[Locked]
    public ?int $statusUserId = null;

    #[Locked]
    public ?string $statusTo = null;

    /** Ticked row ids (as strings, as the checkboxes submit them). @var array<int, string> */
    public array $selected = [];

    /** The "select all" box in the header selects every row of the CURRENT page. */
    public bool $selectPage = false;

    #[Locked]
    public ?string $bulkTo = null;

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function updating(string $property): void
    {
        if ($property === 'search') {
            $this->resetPage();
            $this->clearSelection();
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
        $this->reset('search', 'filters');
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedSelectPage(bool $on): void
    {
        $this->selected = $on
            ? $this->query()->forPage($this->getPage(), $this->perPage)->pluck('users.id')->map(fn ($id) => (string) $id)->all()
            : [];
    }

    public function updatedSelected(): void
    {
        $this->selectPage = false;
    }

    public function updatedPaginators(): void
    {
        $this->clearSelection();
    }

    public function clearSelection(): void
    {
        $this->reset('selected', 'selectPage', 'bulkTo');
    }

    public function clearBulk(): void
    {
        $this->reset('bulkTo');
    }

    public function askBulk(string $to): void
    {
        $this->bulkTo = UserStatus::from($to)->value;
    }

    /** Applies the status to every ticked user through the normal Action, so each one is authorised and audited individually. */
    public function applyBulk(ChangeUserStatus $action): void
    {
        $to = UserStatus::from($this->bulkTo);
        $ids = array_values(array_unique(array_map('intval', $this->selected)));
        $done = 0;
        $skipped = [];

        foreach (User::query()->whereIn('id', $ids)->get() as $target) {
            [$ok] = $this->attempt(fn () => $action->execute(auth()->user(), $target, $to));
            $ok ? $done++ : $skipped[] = $target->name;
        }

        $this->clearSelection();
        $this->toast($skipped === [] ? 'success' : 'warning', "{$done} user(s) set to ".strtolower($to->label()).($skipped === [] ? '.' : '; not changed: '.implode(', ', array_slice($skipped, 0, 5)).'.'));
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

    /** @return array<string, array<string, mixed>> */
    protected function filterFields(): array
    {
        return [
            'status' => ['label' => 'Status', 'type' => 'select', 'column' => 'users.status', 'options' => collect(UserStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()],
            'role' => ['label' => 'Role', 'type' => 'select', 'options' => Role::query()->orderBy('name')->pluck('name', 'id')->all(),
                'apply' => fn (Builder $q, string $v) => $q->whereHas('roles', fn ($r) => $r->where('roles.id', (int) $v))],
            'name' => ['label' => 'Name', 'type' => 'text', 'column' => 'users.name'],
            'username' => ['label' => 'Username', 'type' => 'text', 'column' => 'users.username'],
            'email' => ['label' => 'Email', 'type' => 'text', 'column' => 'users.email'],
            'last_login' => ['label' => 'Last login', 'type' => 'date', 'column' => 'users.last_login_at'],
            'created' => ['label' => 'Created', 'type' => 'date', 'column' => 'users.created_at'],
        ];
    }

    private function query(): Builder
    {
        return User::query()
            ->with('roles:id,name')
            ->when($this->search !== '', function ($q) {
                $term = '%'.addcslashes(trim($this->search), '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('username', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->tap(fn ($q) => $this->applyFilterBuilder($q))
            ->orderBy(in_array($this->sort, self::SORTABLE, true) ? $this->sort : 'created_at', $this->dir === 'asc' ? 'asc' : 'desc')
            ->orderBy('users.id');
    }

    public function render(): View
    {
        $users = $this->query()->paginate($this->perPage);

        return view('modules.core.users.index', [
            'users' => $users,
            'builder' => $this->filterBuilderData(),
            'columns' => self::COLUMNS,
            'bulkLabel' => $this->bulkTo ? UserStatus::from($this->bulkTo)->label() : null,
            'bulkTo' => $this->bulkTo,
            'statusUser' => $this->statusUserId ? User::find($this->statusUserId) : null,
        ]);
    }
}
