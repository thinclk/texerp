<?php

namespace App\Modules\Core\Livewire\Users;

use App\Models\User;
use App\Modules\Core\Actions\Users\CreateUser;
use App\Modules\Core\Actions\Users\SyncUserRoles;
use App\Modules\Core\Actions\Users\UpdateUser;
use App\Modules\Core\Livewire\Concerns\InteractsWithActions;
use App\Modules\Core\Services\PrivilegeGuard;
use App\Modules\Core\Support\PasswordRules;
use App\Modules\Core\Support\UserRules;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Create (no route user) or edit (route user) a user account. */
#[Title('User')]
class Form extends Component
{
    use InteractsWithActions;

    #[Locked]
    public ?int $userId = null;

    public string $tab = 'details';

    public string $name = '';

    public string $username = '';

    public string $email = '';

    public string $password = '';

    public bool $mustChangePassword = true;

    /** @var array<int, int|string> */
    public array $roleIds = [];

    /** True while the one-time temporary-password dialog is open. */
    #[Locked]
    public bool $passwordGenerated = false;

    /**
     * Plaintext generated password, shown ONCE. Not a public property on purpose: public state is
     * serialised into the browser-visible snapshot and re-posted on every request, even when locked.
     * A protected property exists only for the request that created it.
     */
    protected ?string $generatedPassword = null;

    #[Locked]
    public ?int $createdUserId = null;

    public function updatedTab(): void
    {
        if (! in_array($this->tab, ['details', 'roles'], true)) {
            $this->tab = 'details';
        }
    }

    public function mount(?User $user = null): void
    {
        if ($user?->exists) {
            $this->authorize('update', $user);
            $this->userId = $user->id;
            $this->name = $user->name;
            $this->username = $user->username;
            $this->email = (string) $user->email;
            $this->roleIds = $user->roles()->pluck('roles.id')->map(fn ($id) => (string) $id)->all();
        } else {
            $this->authorize('create', User::class);
        }
    }

    private function editing(): ?User
    {
        return $this->userId ? User::findOrFail($this->userId) : null;
    }

    public function save(CreateUser $create, UpdateUser $update, SyncUserRoles $syncRoles): void
    {
        $actor = auth()->user();
        $editing = $this->editing();

        $data = UserRules::normalise(['name' => $this->name, 'username' => $this->username, 'email' => $this->email]);
        $this->name = $data['name'];
        $this->username = $data['username'];
        $this->email = (string) $data['email'];

        $this->validate([
            'name' => UserRules::name(),
            'username' => UserRules::username($editing?->id),
            'email' => UserRules::email($editing?->id),
            'password' => $editing ? ['nullable'] : ['nullable', PasswordRules::standard()],
            'roleIds' => ['array'],
            'roleIds.*' => ['integer', 'exists:roles,id'],
        ], UserRules::messages());

        if ($editing) {
            [$ok] = $this->attempt(function () use ($actor, $editing, $update, $syncRoles, $data) {
                DB::transaction(function () use ($actor, $editing, $update, $syncRoles, $data) {
                    $update->execute($actor, $editing, $data);
                    if ($this->rolesEditable($editing)) {
                        $syncRoles->execute($actor, $editing->refresh(), $this->roleIds);
                    }
                });
            });
            if ($ok) {
                session()->flash('success', 'User updated.'); // survives the redirect
                $this->redirectRoute('core.users.show', $editing, navigate: false);
            }

            return;
        }

        $plain = $this->password !== '' ? $this->password : PasswordRules::generate();
        [$ok, $user] = $this->attempt(fn () => $create->execute($actor, [
            ...$data,
            'password' => $plain,
            'must_change_password' => $this->mustChangePassword,
        ], $actor->can('core.users.assign-roles') ? $this->roleIds : []));

        if (! $ok) {
            return;
        }

        $this->createdUserId = $user->id;
        if ($this->password === '') {
            $this->passwordGenerated = true;
            $this->generatedPassword = $plain; // rendered once, then gone
            $this->toast('success', 'User created.');
        } else {
            session()->flash('success', 'User created.');
            $this->redirectRoute('core.users.show', $user);
        }
        $this->password = '';
    }

    public function finish(): void
    {
        $id = $this->createdUserId;
        $this->passwordGenerated = false;
        $this->generatedPassword = null;
        session()->flash('success', 'User created.');
        $this->redirectRoute('core.users.show', $id);
    }

    private function rolesEditable(?User $editing): bool
    {
        $actor = auth()->user();

        return $actor->can('core.users.assign-roles') && (! $editing || $actor->isNot($editing));
    }

    public function render(PrivilegeGuard $guard): View
    {
        $editing = $this->editing();

        return view('modules.core.users.form', [
            'editing' => $editing,
            'assignable' => $guard->assignableRoles(auth()->user()),
            'rolesEditable' => $this->rolesEditable($editing),
            'generatedPassword' => $this->generatedPassword,
        ]);
    }
}
