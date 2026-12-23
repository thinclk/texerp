<?php

namespace App\Modules\Core\Livewire\Users;

use App\Models\User;
use App\Modules\Core\Actions\Users\ChangeUserStatus;
use App\Modules\Core\Actions\Users\RequirePasswordChange;
use App\Modules\Core\Actions\Users\ResetUserPassword;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Livewire\Concerns\InteractsWithActions;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Support\PasswordRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('User')]
class Show extends Component
{
    use InteractsWithActions, WithPagination;

    #[Locked]
    public int $userId;

    public string $tab = 'overview';

    /** @var 'status'|'reset'|'require'|null */
    #[Locked]
    public ?string $modal = null;

    #[Locked]
    public ?string $statusTo = null;

    public string $newPassword = '';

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
    }

    private function user(): User
    {
        return User::query()->with('roles.permissions')->findOrFail($this->userId);
    }

    public function updatedTab(): void
    {
        $this->resetPage();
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

        $activity = $this->tab === 'activity' && $actor->can('core.audit.view')
            ? AuditLog::query()->with('user:id,name,username')
                ->where(fn ($q) => $q->where(fn ($e) => $e->where('entity_type', 'User')->where('entity_id', $user->id))->orWhere('user_id', $user->id))
                ->latest('id')->paginate(10)
            : null;

        return view('modules.core.users.show', [
            'user' => $user,
            'activity' => $activity,
            'revealedPassword' => $this->revealedPassword,
            'can' => [
                'update' => $actor->can('update', $user),
                'activate' => $actor->can('activate', $user),
                'deactivate' => $actor->can('deactivate', $user),
                'suspend' => $actor->can('suspend', $user),
                'reset' => $actor->can('resetPassword', $user),
                'audit' => $actor->can('core.audit.view'),
            ],
        ]);
    }
}
