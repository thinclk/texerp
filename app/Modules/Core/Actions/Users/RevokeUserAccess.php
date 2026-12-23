<?php

namespace App\Modules\Core\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Ends every way a user could still be signed in:
 *  - sessions_revoked_at invalidates all sessions issued before now (any session
 *    driver, and it stays in force if the account is later reactivated);
 *  - the remember-me token is rotated;
 *  - with the database session driver, stored sessions are deleted outright.
 */
class RevokeUserAccess
{
    public function execute(User $user): void
    {
        $user->forceFill([
            'remember_token' => Str::random(60),
            'sessions_revoked_at' => now(),
        ])->save();

        if (config('session.driver') === 'database' && Schema::hasTable(config('session.table', 'sessions'))) {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
        }
    }
}
