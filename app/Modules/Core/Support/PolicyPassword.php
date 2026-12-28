<?php

namespace App\Modules\Core\Support;

use Illuminate\Validation\Rules\Password;

/**
 * Laravel's password rule plus a byte-length ceiling. bcrypt only uses the first
 * 72 bytes of its input, so a longer value would silently weaken a user's chosen
 * password (two different long passwords sharing a prefix would be equal).
 * Rejecting such input is safer than truncating it. Multi-byte characters count by bytes.
 */
class PolicyPassword extends Password
{
    public const MAX_BYTES = 72;

    public function passes($attribute, $value)
    {
        if (is_string($value) && strlen($value) > self::MAX_BYTES) {
            $this->messages = [];

            return $this->fail('The :attribute is too long (at most '.self::MAX_BYTES.' bytes; non-English characters use more than one byte each).');
        }

        return parent::passes($attribute, $value);
    }
}
