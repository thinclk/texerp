<?php

namespace App\Modules\Core\Support;

use Illuminate\Validation\Rule;

/** Shared role validation (Livewire forms now; API Form Requests later). */
final class RoleRules
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(?int $ignoreId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($ignoreId)],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
