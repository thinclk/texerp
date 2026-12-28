<?php

namespace App\Modules\Organisation\Listeners;

use App\Modules\Core\Events\UserCreated;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Organisation\Models\UserAccessScope;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Support\Facades\DB;

/**
 * A division- or department-restricted administrator must not be able to mint an unrestricted
 * account (that would be a way to widen their own reach). A new user therefore starts with the
 * creator's own restrictions; someone entitled to do so can narrow or (if themselves unrestricted)
 * widen it afterwards through SetUserAccessScope, which enforces the same rule.
 */
class InheritCreatorAccessScope
{
    public function __construct(private readonly AccessScope $scope, private readonly AuditLogger $audit) {}

    public function handle(UserCreated $event): void
    {
        $divisions = $this->scope->divisionIds($event->actor);
        $departments = $this->scope->departmentIds($event->actor);
        if ($divisions === null && $departments === null) {
            return; // an unrestricted creator creates an unrestricted user, as before
        }

        $user = $event->user;
        UserAccessScope::query()->updateOrCreate(['user_id' => $user->id], [
            'division_mode' => $divisions === null ? UserAccessScope::ALL : UserAccessScope::RESTRICTED,
            'department_mode' => $departments === null ? UserAccessScope::ALL : UserAccessScope::RESTRICTED,
        ]);
        DB::table('user_divisions')->insert(array_map(fn ($id) => ['user_id' => $user->id, 'division_id' => $id], $divisions ?? []));
        DB::table('user_departments')->insert(array_map(fn ($id) => ['user_id' => $user->id, 'department_id' => $id], $departments ?? []));
        $this->scope->forget($user);

        $this->audit->record('org.access_scope.changed', $user, ['scope' => 'none (new account)'], ['scope' => 'inherited from the creator'], $event->actor, $user->username);
    }
}
