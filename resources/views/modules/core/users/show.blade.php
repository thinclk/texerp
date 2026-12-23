<div>
    <x-ui.page-header :title="$user->name" :subtitle="'@'.$user->username"
        :breadcrumbs="['Home' => route('core.home'), 'Administration' => route('core.workspaces.show', 'administration'), 'Users' => route('core.users.index'), $user->name => null]">
        <x-slot:badge>
            <x-ui.status-badge :status="$user->status" />
            <span wire:dirty class="rounded-full bg-warning/15 px-2 py-0.5 text-xs font-medium text-warning">Not Saved</span>
        </x-slot:badge>
        <x-slot:actions>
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
            {{-- Previous / next record (the list's default order, newest first) --}}
            <div class="flex items-center gap-1" role="group" aria-label="Browse users">
                @if ($previous)
                    <x-ui.icon-button icon="chevron-left" label="Previous user" class="border border-line bg-surface" :href="route('core.users.show', $previous->id)" />
                @else
                    <x-ui.icon-button icon="chevron-left" label="Previous user (none)" disabled class="border border-line bg-surface cursor-not-allowed opacity-40" />
                @endif
                @if ($next)
                    <x-ui.icon-button icon="chevron-right" label="Next user" class="border border-line bg-surface" :href="route('core.users.show', $next->id)" />
                @else
                    <x-ui.icon-button icon="chevron-right" label="Next user (none)" disabled class="border border-line bg-surface cursor-not-allowed opacity-40" />
                @endif
            </div>
            @if ($can['update'])<x-ui.button variant="primary" icon="check" wire:click="save" loading="save">Save</x-ui.button>@endif
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.tabs :tabs="array_filter(['details' => 'User Details', 'roles' => 'Roles & Permissions', 'access' => $can['scope'] ? 'Organisation Access' : null, 'settings' => 'Settings'])" :active="$tab" />

    @if ($tab === 'details')
        <div class="grid gap-4 lg:grid-cols-3">
            <x-ui.card title="Basic Info" class="lg:col-span-2">
                <div>
                    <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                        <x-form.field label="Full name" name="name" required><x-form.input name="name" wire:model="name" autocomplete="off" :disabled="! $can['update']" /></x-form.field>
                        <x-form.field label="Username" name="username" required><x-form.input name="username" wire:model="username" autocomplete="off" autocapitalize="none" :disabled="! $can['update']" /></x-form.field>
                        <x-form.field label="Email" name="email"><x-form.input name="email" type="email" wire:model="email" autocomplete="off" :disabled="! $can['update']" /></x-form.field>
                        <div><p class="mb-1 text-xs text-muted">Status</p><x-ui.status-badge :status="$user->status" /></div>
                    </div>
                </div>
            </x-ui.card>

            <x-ui.record-info :record="$user">
                <div class="flex justify-center pb-1"><x-ui.avatar :user="$user" class="size-20 text-xl" /></div>
                <div><dt class="text-xs text-muted">Last login</dt><dd>{{ $user->last_login_at ? $user->last_login_at->format('j M Y H:i').' · '.$user->last_login_at->diffForHumans() : 'Never' }}</dd></div>
            </x-ui.record-info>
        </div>
    @elseif ($tab === 'access' && $can['scope'])
        <livewire:org.user-access :user-id="$user->id" :key="'access-'.$user->id" />
    @elseif ($tab === 'roles')
        <x-ui.card title="Roles" class="max-w-3xl">
            @if ($rolesEditable && $assignable->isNotEmpty())
                <p class="mb-3 text-sm text-muted">Tick the roles this user should hold, then press Save. A role grants the permissions set on its own page (Roles → the role).</p>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($assignable as $role)
                        <x-form.checkbox wire:model="roleIds" value="{{ $role->id }}" :label="$role->name" />
                    @endforeach
                </div>
                <x-form.error name="roleIds" />
            @else
                @forelse ($user->roles as $role)
                    <div class="mb-1 flex items-center justify-between gap-2">
                        @can('view', $role)
                            <a href="{{ route('core.roles.show', $role) }}" class="hover:text-brand hover:underline underline-offset-2">{{ $role->name }}</a>
                        @else
                            <span>{{ $role->name }}</span>
                        @endcan
                        <span class="text-xs text-muted">{{ $role->permissions->count() }} permissions</span>
                    </div>
                @empty
                    <p class="text-sm text-muted">No roles assigned.</p>
                @endforelse
            @endif
        </x-ui.card>
    @else
        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="Security">
                <dl class="grid gap-y-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs text-muted">Password change required</dt><dd>{{ $user->must_change_password ? 'Yes' : 'No' }}</dd></div>
                    <div><dt class="text-xs text-muted">Email verified</dt><dd>{{ $user->email ? ($user->email_verified_at ? $user->email_verified_at->format('j M Y') : 'Not verified') : '—' }}</dd></div>
                    <div><dt class="text-xs text-muted">Sessions last revoked</dt><dd>{{ $user->sessions_revoked_at?->format('j M Y H:i') ?? 'Never' }}</dd></div>
                </dl>
            </x-ui.card>
            <x-ui.card title="Preferences">
                <dl class="grid gap-y-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs text-muted">Theme</dt><dd>{{ $user->preferred_theme?->label() ?? 'System' }}</dd></div>
                    <div><dt class="text-xs text-muted">Language</dt><dd>{{ config('tex.locales')[$user->preferred_locale ?? app()->getLocale()] ?? 'English' }}</dd></div>
                    <div><dt class="text-xs text-muted">Time zone</dt><dd>{{ config('app.timezone') }}</dd></div>
                </dl>
            </x-ui.card>
        </div>
    @endif

    {{-- Activity timeline, shown under every tab --}}
    @if ($activity !== null)
        <section class="mt-6" aria-labelledby="activity-heading">
            <h2 id="activity-heading" class="mb-3 text-base font-semibold">Activity</h2>
            <ol class="relative space-y-4 border-l border-line pl-5 text-sm">
                @forelse ($activity as $entry)
                    @foreach (App\Modules\Core\Support\AuditSentence::lines($entry, auth()->user()) as $line)
                        <li wire:key="act-{{ $entry->id }}-{{ $loop->index }}" class="relative">
                            <span class="absolute -left-[1.6rem] top-1.5 size-2 rounded-full bg-muted" aria-hidden="true"></span>
                            <span class="text-ink">{{ $line }}</span>
                            <span class="text-muted"> · <time datetime="{{ $entry->created_at->toIso8601String() }}" title="{{ $entry->created_at->format('j M Y H:i:s') }}">{{ $entry->created_at->diffForHumans() }}</time></span>
                        </li>
                    @endforeach
                @empty
                    <li class="text-muted">No activity recorded.</li>
                @endforelse
            </ol>
            @if ($hasMoreActivity)
                <x-ui.button size="sm" class="mt-3" wire:click="showMoreActivity">Show more</x-ui.button>
            @endif
        </section>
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
