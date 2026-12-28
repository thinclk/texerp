<?php

namespace App\Modules\Core\Livewire\Account;

use App\Modules\Core\Actions\Account\UpdatePreferences;
use App\Modules\Core\Enums\ThemePreference;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Appearance')]
class Appearance extends Component
{
    public string $theme = 'system';

    public string $locale = 'en';

    public function mount(): void
    {
        $user = auth()->user();
        $this->theme = $user->preferred_theme?->value ?? 'system';
        $this->locale = $user->preferred_locale ?? config('app.locale');
    }

    public function save(UpdatePreferences $action): void
    {
        $action->execute(auth()->user(), $this->theme, $this->locale);
        // Apply immediately in this browser as well as saving to the account.
        $this->dispatch('theme-applied', theme: $this->theme);
        $this->dispatch('toast', type: 'success', message: 'Preferences saved.');
    }

    public function render(): View
    {
        return view('modules.core.account.appearance', [
            'themes' => ThemePreference::cases(),
            'locales' => config('tex.locales'),
        ]);
    }
}
