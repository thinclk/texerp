<?php

namespace App\Modules\Core\Events;

use App\Models\User;

/**
 * Dispatched by CreateUser inside its transaction, so a listener's work commits or rolls back
 * together with the new account (e.g. Organisation copying the creator's access scope).
 */
final class UserCreated
{
    public function __construct(public readonly User $user, public readonly User $actor) {}
}
