<?php

namespace App\Modules\Core\Actions\Account;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\UserRules;
use Illuminate\Support\Facades\Validator;

/**
 * What an ordinary user may change about themselves: display name and email.
 * Username, status, roles and password flags are NOT reachable from here.
 */
class UpdateProfile
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array{name: string, email?: ?string}  $data */
    public function execute(User $user, array $data): User
    {
        $data = UserRules::normalise(['name' => $data['name'] ?? '', 'email' => $data['email'] ?? null]);
        Validator::make($data, [
            'name' => UserRules::name(),
            'email' => UserRules::email($user->getKey()),
        ])->validate();

        $user->fill($data);
        $before = $user->getOriginal();
        $dirty = $user->getDirty();
        if ($dirty !== []) {
            $user->save();
            [$old, $new] = $this->audit->diff($before, $dirty);
            $this->audit->record('user.profile_updated', $user, $old, $new, $user);
        }

        return $user;
    }
}
