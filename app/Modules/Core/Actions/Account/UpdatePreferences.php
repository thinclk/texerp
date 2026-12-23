<?php

namespace App\Modules\Core\Actions\Account;

use App\Models\User;
use App\Modules\Core\Enums\ThemePreference;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class UpdatePreferences
{
    public function execute(User $user, ?string $theme = null, ?string $locale = null): User
    {
        $data = Validator::make(
            ['theme' => $theme, 'locale' => $locale],
            [
                'theme' => ['nullable', Rule::enum(ThemePreference::class)],
                'locale' => ['nullable', Rule::in(array_keys(config('tex.locales')))],
            ],
        )->validate();

        if ($data['theme'] !== null) {
            $user->preferred_theme = ThemePreference::from($data['theme']);
        }
        if ($data['locale'] !== null) {
            $user->preferred_locale = $data['locale'];
        }
        $user->save();

        return $user;
    }
}
