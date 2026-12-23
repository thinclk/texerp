<?php

namespace App\Modules\Core\Actions\Users;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\UserRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class UpdateUser
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array{name: string, username: string, email?: ?string}  $data */
    public function execute(User $actor, User $target, array $data): User
    {
        Gate::forUser($actor)->authorize('update', $target);

        $data = UserRules::normalise($data);
        $data = [...$data, ...Validator::make($data, [
            'name' => UserRules::name(),
            'username' => UserRules::username($target->getKey()),
            'email' => UserRules::email($target->getKey()),
        ], UserRules::messages())->validate()];

        return DB::transaction(function () use ($actor, $target, $data) {
            $target->fill(['name' => $data['name'], 'username' => $data['username'], 'email' => $data['email'] ?? null]);

            $before = $target->getOriginal();
            $dirty = $target->getDirty();
            if ($dirty === []) {
                return $target;
            }
            $target->save();

            [$old, $new] = $this->audit->diff($before, $dirty);
            $this->audit->record('user.updated', $target, $old, $new, $actor);

            return $target;
        });
    }
}
