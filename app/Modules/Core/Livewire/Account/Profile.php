<?php

namespace App\Modules\Core\Livewire\Account;

use App\Modules\Core\Actions\Account\StoreAvatar;
use App\Modules\Core\Actions\Account\UpdateProfile;
use App\Modules\Core\Livewire\Concerns\InteractsWithActions;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Self-service profile. Only name, email and picture are editable here. */
#[Title('My Profile')]
class Profile extends Component
{
    use InteractsWithActions, WithFileUploads;

    public string $name = '';

    public string $email = '';

    public $avatar = null;

    public function mount(): void
    {
        $user = auth()->user();
        $this->name = $user->name;
        $this->email = (string) $user->email;
    }

    public function save(UpdateProfile $action): void
    {
        $action->execute(auth()->user(), ['name' => $this->name, 'email' => $this->email]);
        $this->toast('success', 'Profile updated.');
    }

    public function updatedAvatar(StoreAvatar $action): void
    {
        $this->resetErrorBag('avatar');
        $this->attempt(function () use ($action) {
            $action->execute(auth()->user(), $this->avatar);
        }, 'Profile picture updated.');
        $this->avatar = null;
    }

    public function removeAvatar(StoreAvatar $action): void
    {
        $action->remove(auth()->user());
        $this->toast('success', 'Profile picture removed.');
    }

    public function render(): View
    {
        return view('modules.core.account.profile', ['user' => auth()->user()->load('roles')]);
    }
}
