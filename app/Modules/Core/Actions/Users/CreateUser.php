<?php

namespace App\Modules\Core\Actions\Users;

use App\Models\User;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Events\UserCreated;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\PrivilegeGuard;
use App\Modules\Core\Support\PasswordRules;
use App\Modules\Core\Support\UserRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class CreateUser
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PrivilegeGuard $guard,
        private readonly SyncUserRoles $syncRoles,
    ) {}

    /**
     * @param  array{name: string, username: string, email?: ?string, password: string, must_change_password?: bool}  $data
     * @param  array<int, int|string>  $roleIds  requires core.users.assign-roles when non-empty
     */
    public function execute(User $actor, array $data, array $roleIds = []): User
    {
        Gate::forUser($actor)->authorize('create', User::class);

        // Validated here, not only in the UI, so every caller (Livewire, API, imports) gets the same rules.
        $data = UserRules::normalise($data);
        $validated = Validator::make($data, [
            'name' => UserRules::name(),
            'username' => UserRules::username(),
            'email' => UserRules::email(),
            'password' => ['required', 'string', PasswordRules::standard()],
            'must_change_password' => ['nullable', 'boolean'],
        ], UserRules::messages())->validate();
        $data = [...$data, ...$validated];

        return DB::transaction(function () use ($actor, $data, $roleIds) {
            $user = new User(['name' => $data['name'], 'username' => $data['username'], 'email' => $data['email'] ?? null]);
            $user->password = $data['password'];
            $user->status = UserStatus::Active;
            $user->must_change_password = $data['must_change_password'] ?? true;
            $user->save();

            if ($roleIds !== []) {
                $this->syncRoles->assign($actor, $user, $roleIds, audit: false);
            }

            $this->audit->record('user.created', $user, null, [
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'status' => $user->status,
                'must_change_password' => $user->must_change_password,
                'roles' => $user->roles()->pluck('name')->all(),
            ], $actor);

            event(new UserCreated($user, $actor));

            return $user;
        });
    }
}
