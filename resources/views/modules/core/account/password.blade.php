<div>
    <x-ui.page-header title="Change Password" :breadcrumbs="['Home' => route('core.home'), 'Account' => null, 'Change Password' => null]" />
    @unless ($forced) @include('modules.core.account._tabs', ['active' => 'core.account.password']) @endunless

    @if ($forced)
        <x-ui.alert type="warning" class="mb-4 max-w-md">You must choose a new password before you can use Tex.</x-ui.alert>
    @endif

    <x-ui.card class="max-w-md">
        <form wire:submit="save" class="space-y-4">
            <x-form.field label="Current password" name="current_password" required>
                <x-form.password name="current_password" wire:model="current_password" required />
            </x-form.field>
            <x-form.field label="New password" name="password" required hint="At least 10 characters with upper and lower case letters and a number.">
                <x-form.password name="password" wire:model="password" autocomplete="new-password" required />
            </x-form.field>
            <x-form.field label="Confirm new password" name="password_confirmation" required>
                <x-form.password name="password_confirmation" wire:model="password_confirmation" autocomplete="new-password" required />
            </x-form.field>
            <x-ui.button type="submit" variant="primary" loading="save">Change password</x-ui.button>
            <p class="text-xs text-muted">Changing your password signs you out of all other devices.</p>
        </form>
    </x-ui.card>
</div>
