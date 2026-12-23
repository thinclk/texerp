<div>
    <x-ui.page-header :title="$user->name" :subtitle="'@'.$user->username"
        :breadcrumbs="['Home' => route('core.home'), 'Users' => route('core.users.index'), $user->name => null]">
        <x-slot:actions>
            @if ($can['update'])<x-ui.button :href="route('core.users.edit', $user)" icon="pencil">Edit</x-ui.button>@endif
            @if ($can['reset'] || $can['activate'] || $can['deactivate'] || $can['suspend'])
                <x-ui.dropdown width="w-56">
                    <x-slot:trigger><x-ui.button icon="chevron-down">Actions</x-ui.button></x-slot:trigger>
                    @if ($can['reset'])
                        <x-ui.dropdown-item icon="key" wire:click="askReset">Reset password…</x-ui.dropdown-item>
                        <x-ui.dropdown-item icon="lock" wire:click="askRequireChange">Require password change</x-ui.dropdown-item>
                    @endif
                    @if ($can['activate'] && $user->status !== App\Modules\Core\Enums\UserStatus::Active)<x-ui.dropdown-item icon="check" wire:click="askStatus('active')">Activate</x-ui.dropdown-item>@endif
                    @if ($can['deactivate'] && $user->status !== App\Modules\Core\Enums\UserStatus::Inactive)<x-ui.dropdown-item icon="ban" wire:click="askStatus('inactive')">Deactivate</x-ui.dropdown-item>@endif
                    @if ($can['suspend'] && $user->status !== App\Modules\Core\Enums\UserStatus::Suspended)<x-ui.dropdown-item icon="alert" :danger="true" wire:click="askStatus('suspended')">Suspend</x-ui.dropdown-item>@endif
                </x-ui.dropdown>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.tabs :tabs="array_filter(['overview' => 'Overview', 'activity' => $can['audit'] ? 'Activity' : null])" :active="$tab" />

    @if ($tab === 'overview')
        <div class="grid gap-4 lg:grid-cols-3">
            <x-ui.card title="Account" class="lg:col-span-2">
                <div class="flex items-start gap-4">
                    <x-ui.avatar :user="$user" class="size-16 text-lg" />
                    <dl class="grid flex-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs text-muted">Full name</dt><dd>{{ $user->name }}</dd></div>
                        <div><dt class="text-xs text-muted">Username</dt><dd>{{ $user->username }}</dd></div>
                        <div><dt class="text-xs text-muted">Email</dt><dd>{{ $user->email ?? '—' }}</dd></div>
                        <div><dt class="text-xs text-muted">Status</dt><dd><x-ui.status-badge :status="$user->status" /></dd></div>
                        <div><dt class="text-xs text-muted">Last login</dt><dd>{{ $user->last_login_at?->format('j M Y H:i') ?? 'Never' }}</dd></div>
                        <div><dt class="text-xs text-muted">Created</dt><dd>{{ $user->created_at->format('j M Y H:i') }}</dd></div>
                        <div><dt class="text-xs text-muted">Password change required</dt><dd>{{ $user->must_change_password ? 'Yes' : 'No' }}</dd></div>
                    </dl>
                </div>
            </x-ui.card>

            <x-ui.card title="Roles">
                @forelse ($user->roles as $role)
                    <div class="mb-1 flex items-center justify-between gap-2">
                        @can('view', $role)
                            <a href="{{ route('core.roles.show', $role) }}" class="hover:text-brand">{{ $role->name }}</a>
                        @else
                            <span>{{ $role->name }}</span>
                        @endcan
                        <span class="text-xs text-muted">{{ $role->permissions->count() }} permissions</span>
                    </div>
                @empty
                    <p class="text-sm text-muted">No roles assigned.</p>
                @endforelse
            </x-ui.card>
        </div>
    @elseif ($tab === 'activity' && $activity)
        <x-ui.card :padding="false">
            <x-ui.table>
                <thead><tr><x-ui.th>When</x-ui.th><x-ui.th>Event</x-ui.th><x-ui.th>By</x-ui.th><x-ui.th>IP</x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($activity as $entry)
                        <tr wire:key="act-{{ $entry->id }}">
                            <td class="whitespace-nowrap px-3 py-2 text-muted">{{ $entry->created_at->format('j M Y H:i:s') }}</td>
                            <td class="px-3 py-2"><x-ui.badge>{{ $entry->event }}</x-ui.badge></td>
                            <td class="px-3 py-2">{{ $entry->user?->name ?? 'System' }}</td>
                            <td class="px-3 py-2 text-muted">{{ $entry->ip_address ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><x-ui.empty-state title="No activity recorded" /></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
            <x-ui.pagination :paginator="$activity" noun="events" />
        </x-ui.card>
    @endif

    {{-- Status confirmation --}}
    <x-ui.confirm :show="$modal === 'status'" title="Change account status" confirm="applyStatus" :variant="$statusTo === 'suspended' ? 'danger' : 'primary'">
        @if ($statusTo)
            <p>Set <strong>{{ $user->name }}</strong> to <strong>{{ strtolower(App\Modules\Core\Enums\UserStatus::from($statusTo)->label()) }}</strong>?</p>
            @if ($statusTo !== 'active')<p class="mt-2 text-muted">They will be signed out immediately.</p>@endif
        @endif
    </x-ui.confirm>

    <x-ui.confirm :show="$modal === 'require'" title="Require password change" confirm="requireChange">
        <p><strong>{{ $user->name }}</strong> will be asked to set a new password at their next request.</p>
    </x-ui.confirm>

    {{-- Administrator-assisted password reset --}}
    <x-ui.modal :show="$modal === 'reset'" title="Reset password">
        @if ($passwordRevealed)
            @if ($revealedPassword)
            <p class="mb-2">Temporary password for <strong>{{ $user->name }}</strong>. <strong>It will not be shown again.</strong></p>
            <div x-data="{ copied: false }" class="flex items-center gap-2">
                <code class="flex-1 select-all rounded bg-surface-muted px-3 py-2 font-mono text-sm">{{ $revealedPassword }}</code>
                <x-ui.button size="sm" x-on:click="navigator.clipboard.writeText('{{ $revealedPassword }}'); copied = true"><span x-text="copied ? 'Copied' : 'Copy'"></span></x-ui.button>
            </div>
            <p class="mt-2 text-muted">Their other sessions have been signed out.</p>
            @else
                <p>The temporary password is no longer available for security reasons. Reset the password again if it was not recorded.</p>
            @endif
            <x-slot:footer><x-ui.button variant="primary" wire:click="closeModal">Done</x-ui.button></x-slot:footer>
        @else
            <p class="mb-3 text-muted">Sets a new password for <strong class="text-ink">{{ $user->name }}</strong> and signs out their sessions. Leave blank to generate one.</p>
            <x-form.field label="New password (optional)" name="newPassword">
                <x-form.password name="newPassword" wire:model="newPassword" autocomplete="new-password" />
            </x-form.field>
            <div class="mt-3"><x-form.checkbox wire:model="resetRequireChange" label="Require a change at next sign-in" /></div>
            <x-slot:footer>
                <x-ui.button wire:click="closeModal">Cancel</x-ui.button>
                <x-ui.button variant="primary" wire:click="resetPassword" loading="resetPassword">Reset password</x-ui.button>
            </x-slot:footer>
        @endif
    </x-ui.modal>
</div>
