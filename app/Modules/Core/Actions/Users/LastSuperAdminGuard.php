<?php

namespace App\Modules\Core\Actions\Users;

use App\Models\User;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Invariant: at least one ACTIVE Super Administrator must always exist.
 * Call inside the transaction that performs the demoting change.
 *
 * Concurrency: the check locks the user AND role-assignment rows of EVERY Super
 * Administrator, the leaving user included, in a fixed order, using a join so the
 * read is a current (locking) read rather than a snapshot read. Two concurrent
 * demotions therefore serialise on the same rows, and the second one sees the
 * first one's committed result. (Locking only "the others" would let two admins
 * demote each other at the same moment.)
 */
class LastSuperAdminGuard
{
    public function ensureAnotherActiveRemains(User $leaving): void
    {
        $tables = config('permission.table_names');
        $columns = config('permission.column_names');

        $admins = DB::table('users')
            ->join($tables['model_has_roles'].' as mhr', function ($join) use ($columns) {
                $join->on('mhr.'.$columns['model_morph_key'], '=', 'users.id')
                    ->where('mhr.model_type', (new User)->getMorphClass());
            })
            ->join($tables['roles'].' as r', 'r.id', '=', 'mhr.role_id')
            ->where('r.name', config('tex.super_admin_role'))
            ->where('r.guard_name', 'web')
            ->orderBy('users.id')
            ->lockForUpdate()
            ->get(['users.id', 'users.status']);

        $active = UserStatus::Active->value;
        $leavingIsActiveAdmin = $admins->contains(fn ($a) => (int) $a->id === (int) $leaving->getKey() && $a->status === $active);
        $others = $admins->filter(fn ($a) => (int) $a->id !== (int) $leaving->getKey() && $a->status === $active)->count();

        if ($leavingIsActiveAdmin && $others === 0) {
            throw new DomainException('At least one active Super Administrator must remain.');
        }
    }
}
