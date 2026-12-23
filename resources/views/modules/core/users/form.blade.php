<div>
    {{-- Same page layout as an existing user (see users/show): header, tabs, Basic Info + Record cards. --}}
    <x-ui.page-header :title="$editing ? $editing->name : 'New User'"
        :breadcrumbs="['Home' => route('core.home'), 'Administration' => route('core.workspaces.show', 'administration'), 'Users' => route('core.users.index'), ($editing ? $editing->name : 'New User') => null]">
        <x-slot:badge>
            <span class="rounded-full bg-warning/15 px-2 py-0.5 text-xs font-medium text-warning" wire:dirty>Not Saved</span>
            @unless ($editing)<span class="rounded-full bg-warning/15 px-2 py-0.5 text-xs font-medium text-warning" wire:dirty.remove>New</span>@endunless
        </x-slot:badge>
        <x-slot:actions>
            <x-ui.button :href="$editing ? route('core.users.show', $editing) : route('core.users.index')">Cancel</x-ui.button>
            <x-ui.button variant="primary" icon="check" wire:click="save" loading="save">Save</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.tabs :tabs="['details' => 'User Details', 'roles' => 'Roles & Permissions']" :active="$tab" />

    @if ($tab === 'details')
        <form wire:submit="save" class="grid gap-4 lg:grid-cols-3">
            <x-ui.card title="Basic Info" class="lg:col-span-2">
                <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                    <x-form.field label="Full name" name="name" required class="sm:col-span-2">
                        <x-form.input name="name" wire:model="name" autocomplete="off" required autofocus />
                    </x-form.field>
                    <x-form.field label="Username" name="username" required hint="Lower-case letters, numbers, dot, dash, underscore. Used to sign in.">
                        <x-form.input name="username" wire:model="username" autocomplete="off" autocapitalize="none" required />
                    </x-form.field>
                    <x-form.field label="Email (optional)" name="email" hint="Can also be used to sign in.">
                        <x-form.input name="email" type="email" wire:model="email" autocomplete="off" />
                    </x-form.field>

                    @unless ($editing)
                        <x-form.field label="Initial password (optional)" name="password" class="sm:col-span-2" hint="Leave blank and one is generated for you (shown once after saving).">
                            <x-form.password name="password" wire:model="password" autocomplete="new-password" />
                        </x-form.field>
                        <div class="sm:col-span-2">
                            <x-form.checkbox wire:model="mustChangePassword" label="Require a password change at first sign-in" />
                        </div>
                    @endunless
                </div>
                <button type="submit" class="sr-only" tabindex="-1">Save</button>
            </x-ui.card>

            <x-ui.card title="Record">
                <dl class="space-y-3 text-sm">
                    <div><dt class="text-xs text-muted">Status</dt><dd>{{ $editing ? $editing->status->label() : 'Active' }} <span class="text-muted">· set automatically</span></dd></div>
                    <div><dt class="text-xs text-muted">Last login</dt><dd>Never</dd></div>
                    <div><dt class="text-xs text-muted">Created</dt><dd class="text-muted">{{ $editing ? $editing->created_at->format('j M Y H:i') : 'Filled in when you save' }}</dd></div>
                    <div><dt class="text-xs text-muted">Last updated</dt><dd class="text-muted">{{ $editing ? $editing->updated_at->format('j M Y H:i') : 'Filled in when you save' }}</dd></div>
                </dl>
            </x-ui.card>
        </form>
    @else
        <x-ui.card title="Roles" class="max-w-3xl">
            @if (! $rolesEditable)
                <p class="text-sm text-muted">
                    @if ($editing && auth()->user()->is($editing)) You cannot change your own roles. @else You are not allowed to assign roles. @endif
                </p>
            @elseif ($assignable->isEmpty())
                <p class="text-sm text-muted">There are no roles you can assign.</p>
            @else
                <p class="mb-3 text-sm text-muted">Optional. Tick the roles this user should hold, then press Save. What a role allows is set on the role's own page.</p>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($assignable as $role)
                        <x-form.checkbox wire:model="roleIds" value="{{ $role->id }}" :label="$role->name" />
                    @endforeach
                </div>
                <x-form.error name="roleIds" />
            @endif
        </x-ui.card>
    @endif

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
