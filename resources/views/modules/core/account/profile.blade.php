<div>
    <x-ui.page-header title="My Profile" :breadcrumbs="['Home' => route('core.home'), 'Account' => null, 'My Profile' => null]" />
    @include('modules.core.account._tabs', ['active' => 'core.account.profile'])

    <div class="grid max-w-4xl gap-4 lg:grid-cols-3">
        <x-ui.card title="Profile picture" class="lg:col-span-1">
            <div class="flex flex-col items-center gap-3">
                <x-ui.avatar :user="$user" class="size-24 text-2xl" />
                <div class="flex flex-wrap justify-center gap-2">
                    <label class="inline-flex cursor-pointer items-center gap-1.5 rounded border border-line bg-surface px-3 py-1.5 text-sm hover:bg-surface-muted focus-within:outline-2 focus-within:outline-brand">
                        <x-ui.icon name="camera" class="size-4" /> Upload
                        <input type="file" wire:model="avatar" accept="image/png,image/jpeg,image/webp" class="sr-only">
                    </label>
                    @if ($user->hasAvatar())<x-ui.button wire:click="removeAvatar" icon="trash">Remove</x-ui.button>@endif
                </div>
                <div wire:loading wire:target="avatar" class="text-xs text-muted">Uploading…</div>
                <x-form.error name="avatar" />
                <p class="text-center text-xs text-muted">JPG, PNG or WebP up to 2 MB.</p>
            </div>
        </x-ui.card>

        <div class="space-y-4 lg:col-span-2">
            <x-ui.card title="General information">
                <form wire:submit="save" class="grid gap-4 sm:grid-cols-2">
                    <x-form.field label="Full name" name="name" required class="sm:col-span-2"><x-form.input name="name" wire:model="name" required /></x-form.field>
                    <x-form.field label="Username" name="username" hint="Changed by an administrator."><x-form.input name="username" :value="$user->username" disabled /></x-form.field>
                    <x-form.field label="Email" name="email"><x-form.input name="email" type="email" wire:model="email" /></x-form.field>
                    <div class="sm:col-span-2"><x-ui.button type="submit" variant="primary" loading="save">Save changes</x-ui.button></div>
                </form>
            </x-ui.card>

            <x-ui.card title="Account">
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs text-muted">Status</dt><dd><x-ui.status-badge :status="$user->status" /></dd></div>
                    <div><dt class="text-xs text-muted">Last login</dt><dd>{{ $user->last_login_at?->format('j M Y H:i') ?? 'Never' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs text-muted">Roles</dt>
                        <dd class="mt-0.5 flex flex-wrap gap-1">@forelse ($user->roles as $role)<x-ui.badge variant="brand">{{ $role->name }}</x-ui.badge>@empty<span class="text-muted">None</span>@endforelse</dd>
                    </div>
                </dl>
                <p class="mt-3 text-xs text-muted">Roles, permissions and account status are managed by an administrator.</p>
            </x-ui.card>
        </div>
    </div>
</div>
