<?php

namespace App\Modules\Core\Livewire\Account;

use App\Modules\Core\Actions\Account\ChangeOwnPassword;
use App\Modules\Core\Support\PasswordRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Change Password')]
class ChangePassword extends Component
{
    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function save(ChangeOwnPassword $action): void
    {
        $this->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', PasswordRules::standard()],
        ]);

        $user = auth()->user();
        $forced = $user->must_change_password;
        $action->execute($user, $this->current_password, $this->password);
        $this->reset('current_password', 'password', 'password_confirmation');

        session()->flash('success', 'Your password has been changed.');
        if ($forced) {
            $this->redirectRoute('core.home');

            return;
        }
        $this->dispatch('toast', type: 'success', message: 'Your password has been changed.');
    }

    public function render(): View
    {
        return view('modules.core.account.password', ['forced' => auth()->user()->must_change_password]);
    }
}
