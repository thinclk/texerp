<?php

namespace App\Modules\Core\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Shared validation rules for user identity fields (Form Requests, Livewire
 * forms and Actions all use these so the rules cannot drift apart).
 *
 * Login identities are unambiguous by construction: a username can never
 * contain "@", so it can never equal anyone's email address.
 */
final class UserRules
{
    /** Trim and lower-case identity fields; blank email becomes null. */
    public static function normalise(array $data): array
    {
        if (array_key_exists('username', $data)) {
            $data['username'] = Str::lower(trim((string) $data['username']));
        }
        if (array_key_exists('email', $data)) {
            $email = Str::lower(trim((string) $data['email']));
            $data['email'] = $email === '' ? null : $email;
        }
        if (array_key_exists('name', $data)) {
            $data['name'] = trim((string) $data['name']);
        }

        return $data;
    }

    /** @return array<int, mixed> */
    public static function name(): array
    {
        return ['required', 'string', 'max:120'];
    }

    /** @return array<int, mixed> */
    public static function username(?int $ignoreId = null): array
    {
        return [
            'required', 'string', 'min:3', 'max:64',
            'regex:/^[a-z0-9][a-z0-9._-]*$/',
            Rule::unique('users', 'username')->ignore($ignoreId),
            // Defence in depth: refuse a username equal to anybody's email address.
            function (string $attribute, mixed $value, Closure $fail) use ($ignoreId) {
                $clash = DB::table('users')->where('email', $value)
                    ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();
                if ($clash) {
                    $fail('This username conflicts with another account.');
                }
            },
        ];
    }

    /** @return array<int, mixed> */
    public static function email(?int $ignoreId = null): array
    {
        return [
            'nullable', 'string', 'max:255', 'email:rfc',
            Rule::unique('users', 'email')->ignore($ignoreId),
            function (string $attribute, mixed $value, Closure $fail) use ($ignoreId) {
                $clash = $value !== null && DB::table('users')->where('username', $value)
                    ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();
                if ($clash) {
                    $fail('This email conflicts with another account.');
                }
            },
        ];
    }

    public static function messages(): array
    {
        return [
            'username.regex' => 'Use lower-case letters, numbers, dots, dashes and underscores only (no "@" or spaces).',
        ];
    }
}
