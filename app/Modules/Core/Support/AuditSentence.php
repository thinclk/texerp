<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use App\Modules\Core\Models\AuditLog;
use Illuminate\Support\Str;

/**
 * Turns an audit entry into a short human sentence for activity timelines
 * ("Jane changed the value of Email from a to b"). Presentation only: the raw
 * values were already redacted when the entry was written.
 */
final class AuditSentence
{
    private const LABELS = [
        'name' => 'Full Name', 'username' => 'Username', 'email' => 'Email', 'status' => 'Status',
        'must_change_password' => 'Password Change Required', 'roles' => 'Roles',
    ];

    /** @return array<int, string> one sentence per change */
    public static function lines(AuditLog $entry, ?User $viewer): array
    {
        $who = match (true) {
            $entry->user_id === null => 'System',
            $viewer && $entry->user_id === $viewer->getKey() => 'You',
            default => $entry->user?->name ?? 'Someone',
        };

        $simple = match ($entry->event) {
            'user.created' => 'created this',
            'user.password_reset' => 'reset the password',
            'user.password_change_required' => 'required a password change',
            'user.password_changed' => 'changed the password',
            'user.password_reset_by_token' => 'reset the password using an email link',
            'auth.login' => 'signed in',
            'auth.login_failed' => 'had a failed sign-in attempt',
            'auth.login_blocked' => 'was refused sign-in (account not active)',
            'auth.login_locked' => 'was locked out after too many sign-in attempts',
            'auth.logout' => 'signed out',
            default => null,
        };
        if ($simple !== null) {
            // Events that happen TO the account but are not performed by anyone read better without an actor.
            $actorless = in_array($entry->event, ['auth.login_failed', 'auth.login_blocked', 'auth.login_locked'], true);

            return [$actorless ? ucfirst($simple) : "{$who} {$simple}"];
        }

        $lines = [];
        foreach ($entry->new_values ?? [] as $key => $new) {
            $old = ($entry->old_values ?? [])[$key] ?? null;
            $label = self::LABELS[$key] ?? Str::headline($key);
            $lines[] = "{$who} changed the value of {$label} from ".self::show($old).' to '.self::show($new);
        }

        return $lines ?: ["{$who} ".Str::of($entry->event)->after('.')->replace('_', ' ')];
    }

    private static function show(mixed $value): string
    {
        return match (true) {
            is_array($value) => $value === [] ? 'none' : implode(', ', array_map(fn ($v) => (string) $v, $value)),
            is_bool($value) => $value ? 'Yes' : 'No',
            $value === null || $value === '' => 'blank',
            default => (string) $value,
        };
    }
}
