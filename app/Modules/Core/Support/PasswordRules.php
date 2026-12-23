<?php

namespace App\Modules\Core\Support;

use Illuminate\Validation\Rules\Password;

final class PasswordRules
{
    /** Policy for ordinary accounts. */
    public static function standard(): Password
    {
        return PolicyPassword::min(10)->letters()->mixedCase()->numbers();
    }

    /** Stricter policy for the initial administrator. */
    public static function strict(): Password
    {
        return PolicyPassword::min(12)->letters()->mixedCase()->numbers()->symbols();
    }

    /** A random temporary password that satisfies the standard policy. */
    public static function generate(int $length = 14): string
    {
        $pick = fn (string $set): string => $set[random_int(0, strlen($set) - 1)];
        $chars = [$pick('ABCDEFGHJKLMNPQRSTUVWXYZ'), $pick('abcdefghijkmnpqrstuvwxyz'), $pick('23456789')];
        $all = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        while (count($chars) < $length) {
            $chars[] = $pick($all);
        }
        shuffle($chars);

        return implode('', $chars);
    }
}
