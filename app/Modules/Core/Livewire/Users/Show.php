<?php

namespace App\Modules\Core\Livewire\Users;

use App\Models\User;
use App\Modules\Core\Actions\Users\ChangeUserStatus;
use App\Modules\Core\Actions\Users\RequirePasswordChange;
use App\Modules\Core\Actions\Users\ResetUserPassword;
use App\Modules\Core\Actions\Users\SyncUserRoles;
use App\Modules\Core\Actions\Users\UpdateUser;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Livewire\Concerns\InteractsWithActions;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Services\PrivilegeGuard;
use App\Modules\Core\Support\PasswordRules;
use App\Modules\Core\Support\UserRules;
use App\Modules\Organisation\Models\UserAccessScope;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('User')]
class Show extends Component
{
    use InteractsWithActions;

    #[Locked]
    public int $userId;

    #[Url]
    public string $tab = 'details';

    /** How many timeline entries are shown (grows with "Show more"). */
    public int $activityLimit = 10;

    /** @var 'status'|'reset'|'require'|null */
    #[Locked]
    public ?string $modal = null;

    #[Locked]
    public ?string $statusTo = null;

    public string $newPassword = '';

    // Inline-editable fields (saved from the page header, like an ERPNext form).
    public string $name = '';

    public string $username = '';

    public string $email = '';

    /** @var array<int, int|string> */
    public array $roleIds = [];

    public bool $resetRequireChange = true;

    /** True once a temporary password has been generated for this dialog. */
    #[Locked]
    public bool $passwordRevealed = false;

    /**
     * The plaintext temporary password. Deliberately NOT a public property: public (even #[Locked])
     * state is serialised into the page snapshot, sent to the browser and posted back on every
     * request. A protected property lives only for the single request that produced it, so the
     * password is rendered once and is gone from component state afterwards.
     */
    protected ?string $revealedPassword = null;

    public function mount(User $user): void
    {
        $this->authorize('view', $user);
        $this->userId = $user->id;
        $this->fillFrom($user);
    }

    private function fillFrom(User $user): void
    {
        $this->name = $user->name;
        $this->username = $user->username;
        $this->email = (string) $user->email;
        $this->roleIds = $user->roles()->pluck('roles.id')->map(fn ($id) => (string) $id)->all();
    }

    private function rolesEditable(User $user): bool
    {
        $actor = auth()->user();

        return $actor->can('core.users.assign-roles') && $actor->isNot($user);
    }

    public function save(UpdateUser $update, SyncUserRoles $syncRoles): void
    {
        $actor = auth()->user();
        $user = $this->user();
        $this->authorize('update', $user);

        $data = UserRules::normalise(['name' => $this->name, 'username' => $this->username, 'email' => $this->email]);
        [$this->name, $this->username, $this->email] = [$data['name'], $data['username'], (string) $data['email']];

        $this->validate([
            'name' => UserRules::name(),
            'username' => UserRules::username($user->id),
            'email' => UserRules::email($user->id),
            'roleIds' => ['array'],
            'roleIds.*' => ['integer', 'exists:roles,id'],
        ], UserRules::messages());

        [$ok] = $this->attempt(function () use ($actor, $user, $update, $syncRoles, $data) {
            DB::transaction(function () use ($actor, $user, $update, $syncRoles, $data) {
                $update->execute($actor, $user, $data);
                if ($this->rolesEditable($user)) {
                    $syncRoles->execute($actor, $user->refresh(), $this->roleIds);
                }
            });
        }, 'User saved.');

        if ($ok) {
            $this->fillFrom($this->user());
        }
    }

    private function user(): User
    {
        return User::query()->with('roles.permissions')->findOrFail($this->userId);
    }

    public function updatedTab(): void
    {
        if (! in_array($this->tab, ['details', 'roles', 'settings', 'access'], true)) {
            $this->tab = 'details';
        }
    }

    public function showMoreActivity(): void
    {
        $this->activityLimit = min($this->activityLimit + 10, 100);
    }

    public function askStatus(string $to): void
    {
        $this->statusTo = UserStatus::from($to)->value;
        $this->modal = 'status';
    }

    public function askReset(): void
    {
        $this->reset('newPassword', 'passwordRevealed');
        $this->revealedPassword = null;
        $this->resetRequireChange = true;
        $this->modal = 'reset';
    }

    public function askRequireChange(): void
    {
        $this->modal = 'require';
    }

    public function closeModal(): void
    {
        $this->reset('modal', 'statusTo', 'newPassword', 'passwordRevealed');
        $this->revealedPassword = null;
        $this->resetErrorBag();
    }

    public function applyStatus(ChangeUserStatus $action): void
    {
        $to = UserStatus::from($this->statusTo);
        $this->attempt(fn () => $action->execute(auth()->user(), $this->user(), $to), 'Account is now '.strtolower($to->label()).'.');
        $this->closeModal();
    }

    public function resetPassword(ResetUserPassword $action): void
    {
        if ($this->newPassword !== '') {
            $this->validate(['newPassword' => [PasswordRules::standard()]], attributes: ['newPassword' => 'password']);
        }

        [$ok, $plain] = $this->attempt(fn () => $action->execute(
            auth()->user(), $this->user(), $this->newPassword !== '' ? $this->newPassword : null, $this->resetRequireChange,
        ));

        if ($ok) {
            $this->newPassword = '';
            $this->passwordRevealed = true;
            $this->revealedPassword = $plain;
        }
    }

    public function requireChange(RequirePasswordChange $action): void
    {
        $this->attempt(fn () => $action->execute(auth()->user(), $this->user()), 'The user must change their password at next sign-in.');
        $this->closeModal();
    }

    public function render(): View
    {
        $user = $this->user();
        $actor = auth()->user();

        // The timeline sits under every tab (like the ERPNext form timeline), for those allowed to see audit data.
        $activity = $actor->can('core.audit.view')
            ? AuditLog::query()->with('user:id,name,username')
                ->where('entity_type', 'User')->where('entity_id', $user->id)
                ->latest('id')->limit($this->activityLimit + 1)->get()
            : null;
        $hasMore = $activity !== null && $activity->count() > $this->activityLimit;
        $activity = $activity?->take($this->activityLimit);

        // Previous / next record, in the default list order (newest first).
        $previous = User::query()->where('id', '>', $user->id)->orderBy('id')->first(['id']);
        $next = User::query()->where('id', '<', $user->id)->orderByDesc('id')->first(['id']);

        return view('modules.core.users.show', [
            'user' => $user,
            'activity' => $activity,
            'assignable' => $actor->can('core.users.assign-roles') ? app(PrivilegeGuard::class)->assignableRoles($actor) : collect(),
            'rolesEditable' => $this->rolesEditable($user),
            'hasMoreActivity' => $hasMore ?? false,
            'previous' => $previous,
            'next' => $next,
            'revealedPassword' => $this->revealedPassword,
            'can' => [
                'update' => $actor->can('update', $user),
                'activate' => $actor->can('activate', $user),
                'deactivate' => $actor->can('deactivate', $user),
                'suspend' => $actor->can('suspend', $user),
                'reset' => $actor->can('resetPassword', $user),
                'audit' => $actor->can('core.audit.view'),
                'scope' => class_exists(UserAccessScope::class)
                    && Gate::forUser($actor)->allows('manage', [UserAccessScope::class, $user]),
            ],
        ]);
    }
}
