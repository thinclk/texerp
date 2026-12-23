<div>
    <x-ui.page-header title="Users" :breadcrumbs="['Home' => route('core.home'), 'Administration' => route('core.workspaces.show', 'administration'), 'Users' => null]">
        <x-slot:actions>
            @can('create', App\Models\User::class)
                <x-ui.button variant="primary" icon="plus" :href="route('core.users.create')">New User</x-ui.button>
            @endcan
            @if ($selected !== [])
                <x-ui.dropdown width="w-44">
                    <x-slot:trigger><x-ui.button icon="chevron-down">Actions ({{ count($selected) }})</x-ui.button></x-slot:trigger>
                    <x-ui.dropdown-item icon="check" wire:click="askBulk('active')">Activate</x-ui.dropdown-item>
                    <x-ui.dropdown-item icon="ban" wire:click="askBulk('inactive')">Deactivate</x-ui.dropdown-item>
                    <x-ui.dropdown-item icon="alert" :danger="true" wire:click="askBulk('suspended')">Suspend</x-ui.dropdown-item>
                </x-ui.dropdown>
            @endif
            {{-- Module menu (the three dots): always present, content is specific to this module. --}}
            <x-ui.dropdown width="w-44">
                <x-slot:trigger><x-ui.button icon="dots" aria-label="More options" title="More options"><span class="sr-only">More options</span></x-ui.button></x-slot:trigger>
                <x-ui.dropdown-item icon="refresh" wire:click="$refresh">Refresh list</x-ui.dropdown-item>
            </x-ui.dropdown>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search name, username or email" /></div>
            <x-form.select name="status" wire:model.live="status" class="!w-auto" aria-label="Filter by status">
                <option value="">All statuses</option>
                @foreach ($statuses as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach
            </x-form.select>
            <x-form.select name="role" wire:model.live="role" class="!w-auto" aria-label="Filter by role">
                <option value="">All roles</option>
                @foreach ($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
            </x-form.select>
            @if ($search !== '' || $status !== '' || $role !== '')
                <x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>
            @endif
            <x-ui.record-count :paginator="$users" noun="users" />

        </div>

        <x-ui.table wire:loading.class="opacity-60">
            <thead>
                <tr>
                    <x-ui.th class="w-10"><input type="checkbox" wire:model.live="selectPage" aria-label="Select all users on this page" class="size-4 accent-[var(--tx-brand)]"></x-ui.th>
                    @if ($selected !== [])
                        {{-- Selection replaces the column titles in place, so nothing above the table moves. --}}
                        <x-ui.th colspan="{{ 1 + count($visible) }}" class="normal-case tracking-normal">
                            <span class="flex items-center gap-3 text-xs font-semibold text-ink">
                                <span><strong>{{ count($selected) }}</strong> {{ \Illuminate\Support\Str::plural('user', count($selected)) }} selected</span>
                                <button type="button" wire:click="clearSelection" class="text-brand hover:underline underline-offset-2">Clear</button>
                            </span>
                        </x-ui.th>
                    @else
                    <x-ui.th field="name" :sort="$sort" :dir="$dir">Name</x-ui.th>
                    @if (in_array('username', $visible))<x-ui.th field="username" :sort="$sort" :dir="$dir">Username</x-ui.th>@endif
                    @if (in_array('email', $visible))<x-ui.th field="email" :sort="$sort" :dir="$dir">Email</x-ui.th>@endif
                    @if (in_array('roles', $visible))<x-ui.th>Roles</x-ui.th>@endif
                    @if (in_array('status', $visible))<x-ui.th field="status" :sort="$sort" :dir="$dir">Status</x-ui.th>@endif
                    @if (in_array('last_login_at', $visible))<x-ui.th field="last_login_at" :sort="$sort" :dir="$dir">Last login</x-ui.th>@endif
                    @if (in_array('created_at', $visible))<x-ui.th field="created_at" :sort="$sort" :dir="$dir">Created</x-ui.th>@endif
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($users as $user)
                    <tr wire:key="user-{{ $user->id }}" class="hover:bg-surface-muted/60 {{ in_array((string) $user->id, $selected, true) ? 'bg-brand/5' : '' }}">
                        <td class="px-3 py-2"><input type="checkbox" wire:model.live="selected" value="{{ $user->id }}" aria-label="Select {{ $user->name }}" class="size-4 accent-[var(--tx-brand)]"></td>
                        <td class="px-3 py-2">
                            <a href="{{ route('core.users.show', $user) }}" class="font-medium hover:text-brand hover:underline underline-offset-2">
                                {{ $user->name }}
                            </a>
                        </td>
                        @if (in_array('username', $visible))<td class="px-3 py-2 text-muted">{{ $user->username }}</td>@endif
                        @if (in_array('email', $visible))<td class="px-3 py-2 text-muted">{{ $user->email ?? '—' }}</td>@endif
                        @if (in_array('roles', $visible))
                            <td class="px-3 py-2">
                                <div class="flex flex-wrap gap-1">
                                    @forelse ($user->roles as $r)<x-ui.badge variant="brand">{{ $r->name }}</x-ui.badge>@empty<span class="text-muted">—</span>@endforelse
                                </div>
                            </td>
                        @endif
                        @if (in_array('status', $visible))<td class="px-3 py-2"><x-ui.status-badge :status="$user->status" /></td>@endif
                        @if (in_array('last_login_at', $visible))<td class="whitespace-nowrap px-3 py-2 text-muted">{{ $user->last_login_at?->format('j M Y H:i') ?? 'Never' }}</td>@endif
                        @if (in_array('created_at', $visible))<td class="whitespace-nowrap px-3 py-2 text-muted">{{ $user->created_at->format('j M Y') }}</td>@endif
                    </tr>
                @empty
                    <tr><td colspan="{{ 2 + count($visible) }}">
                        <x-ui.empty-state icon="users" title="No users found" :description="($search || $status || $role) ? 'Try changing or clearing the filters.' : 'Create the first user to get started.'" />
                    </td></tr>
                @endforelse
            </tbody>
        </x-ui.table>

        <x-ui.pagination :paginator="$users" noun="users" :count="false" :per-page="true" />
    </x-ui.card>

    <x-ui.confirm :show="$bulkLabel !== null" title="Change status of selected users" confirm="applyBulk" label="Confirm" cancel="clearBulk" :variant="$bulkTo === 'suspended' ? 'danger' : 'primary'">
        <p>Set <strong>{{ count($selected) }}</strong> selected user(s) to <strong>{{ strtolower($bulkLabel ?? '') }}</strong>?</p>
        <p class="mt-2 text-muted">Users you are not allowed to change, your own account and the last active Super Administrator are skipped and reported. Anyone who leaves "active" is signed out immediately.</p>
    </x-ui.confirm>

    <x-ui.confirm :show="(bool) $statusUser" title="Change account status" confirm="applyStatus" label="Confirm" :variant="$statusTo === 'suspended' ? 'danger' : 'primary'">
        @if ($statusUser)
            <p>Set <strong>{{ $statusUser->name }}</strong> to <strong>{{ strtolower(App\Modules\Core\Enums\UserStatus::from($statusTo)->label()) }}</strong>?</p>
            @if ($statusTo !== 'active')<p class="mt-2 text-muted">They will be signed out immediately and cannot sign in until reactivated.</p>@endif
        @endif
    </x-ui.confirm>
</div>
