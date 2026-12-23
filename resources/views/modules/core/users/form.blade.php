<div>
    <x-ui.page-header :title="$editing ? 'Edit '.$editing->name : 'New User'"
        :breadcrumbs="['Home' => route('core.home'), 'Users' => route('core.users.index'), ($editing ? 'Edit' : 'New') => null]" />

    <form wire:submit="save" class="max-w-2xl space-y-4">
        <x-ui.card title="Account">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.field label="Full name" name="name" required class="sm:col-span-2">
                    <x-form.input name="name" wire:model="name" autocomplete="off" required />
                </x-form.field>
                <x-form.field label="Username" name="username" required hint="Lower-case letters, numbers, dot, dash, underscore. Used to sign in.">
                    <x-form.input name="username" wire:model="username" autocomplete="off" autocapitalize="none" required />
                </x-form.field>
                <x-form.field label="Email" name="email" hint="Optional. Can also be used to sign in.">
                    <x-form.input name="email" type="email" wire:model="email" autocomplete="off" />
                </x-form.field>

                @unless ($editing)
                    <x-form.field label="Initial password" name="password" class="sm:col-span-2" hint="Leave blank to generate a temporary password (shown once after saving).">
                        <x-form.password name="password" wire:model="password" autocomplete="new-password" />
                    </x-form.field>
                    <div class="sm:col-span-2">
                        <x-form.checkbox wire:model="mustChangePassword" label="Require a password change at first sign-in" />
                    </div>
                @endunless
            </div>
        </x-ui.card>

        <x-ui.card title="Roles">
            @if (! $rolesEditable)
                <p class="text-sm text-muted">
                    @if ($editing && auth()->user()->is($editing)) You cannot change your own roles. @else You are not allowed to assign roles. @endif
                </p>
            @elseif ($assignable->isEmpty())
                <p class="text-sm text-muted">There are no roles you can assign.</p>
            @else
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($assignable as $role)
                        <x-form.checkbox wire:model="roleIds" value="{{ $role->id }}" :label="$role->name" />
                    @endforeach
                </div>
                <x-form.error name="roleIds" />
            @endif
        </x-ui.card>

        <div class="flex gap-2">
            <x-ui.button type="submit" variant="primary" loading="save">{{ $editing ? 'Save changes' : 'Create user' }}</x-ui.button>
            <x-ui.button :href="$editing ? route('core.users.show', $editing) : route('core.users.index')">Cancel</x-ui.button>
        </div>
    </form>

    <x-ui.modal :show="$passwordGenerated" title="Temporary password" close="finish">
        @if ($generatedPassword)
        <p class="mb-2">Give this temporary password to the user securely. <strong>It will not be shown again.</strong></p>
        <div x-data="{ copied: false }" class="flex items-center gap-2">
            <code class="flex-1 select-all rounded bg-surface-muted px-3 py-2 font-mono text-sm">{{ $generatedPassword }}</code>
            <x-ui.button size="sm" x-on:click="navigator.clipboard.writeText('{{ $generatedPassword }}'); copied = true"><span x-text="copied ? 'Copied' : 'Copy'"></span></x-ui.button>
        </div>
        @if ($mustChangePassword)<p class="mt-2 text-muted">They will be asked to choose a new password when they first sign in.</p>@endif
        <x-slot:footer><x-ui.button variant="primary" wire:click="finish">Done</x-ui.button></x-slot:footer>
            @else
            <p>The temporary password is no longer available for security reasons. Reset the user's password from their profile if it was not recorded.</p>
            <x-slot:footer><x-ui.button variant="primary" wire:click="finish">Done</x-ui.button></x-slot:footer>
        @endif
    </x-ui.modal>
</div>
