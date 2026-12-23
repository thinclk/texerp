<div>
    <x-ui.page-header title="Users" :breadcrumbs="['Home' => route('core.home'), 'Administration' => null, 'Users' => null]">
        <x-slot:actions>
            @can('create', App\Models\User::class)
                <x-ui.button variant="primary" icon="plus" :href="route('core.users.create')">New User</x-ui.button>
            @endcan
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

            <div class="ml-auto">
                <x-ui.dropdown width="w-44">
                    <x-slot:trigger><x-ui.button size="sm" icon="columns">Columns</x-ui.button></x-slot:trigger>
                    <div class="space-y-1 px-3 py-1" x-on:click.stop>
                        @foreach ($columns as $key => $label)
                            <x-form.checkbox wire:model.live="visible" value="{{ $key }}" :label="$label" />
                        @endforeach
                    </div>
                </x-ui.dropdown>
            </div>
        </div>

        <x-ui.table wire:loading.class="opacity-60">
            <thead>
                <tr>
                    <x-ui.th field="name" :sort="$sort" :dir="$dir">Name</x-ui.th>
                    @if (in_array('username', $visible))<x-ui.th field="username" :sort="$sort" :dir="$dir">Username</x-ui.th>@endif
                    @if (in_array('email', $visible))<x-ui.th field="email" :sort="$sort" :dir="$dir">Email</x-ui.th>@endif
                    @if (in_array('roles', $visible))<x-ui.th>Roles</x-ui.th>@endif
                    @if (in_array('status', $visible))<x-ui.th field="status" :sort="$sort" :dir="$dir">Status</x-ui.th>@endif
                    @if (in_array('last_login_at', $visible))<x-ui.th field="last_login_at" :sort="$sort" :dir="$dir">Last login</x-ui.th>@endif
                    @if (in_array('created_at', $visible))<x-ui.th field="created_at" :sort="$sort" :dir="$dir">Created</x-ui.th>@endif
                    <x-ui.th class="w-10"><span class="sr-only">Actions</span></x-ui.th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($users as $user)
                    <tr wire:key="user-{{ $user->id }}" class="hover:bg-surface-muted/60">
                        <td class="px-3 py-2">
                            <a href="{{ route('core.users.show', $user) }}" class="flex items-center gap-2 font-medium hover:text-brand">
                                <x-ui.avatar :user="$user" class="size-7" />{{ $user->name }}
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
                        <td class="px-3 py-2 text-right">
                            <x-ui.dropdown width="w-44">
                                <x-slot:trigger><x-ui.icon-button icon="dots" label="Actions for {{ $user->name }}" /></x-slot:trigger>
                                <x-ui.dropdown-item :href="route('core.users.show', $user)" icon="eye">View</x-ui.dropdown-item>
                                @can('update', $user)
                                    <x-ui.dropdown-item :href="route('core.users.edit', $user)" icon="pencil">Edit</x-ui.dropdown-item>
                                @endcan
                                @if ($user->status !== App\Modules\Core\Enums\UserStatus::Active)
                                    @can('activate', $user)<x-ui.dropdown-item icon="check" wire:click="askStatus({{ $user->id }}, 'active')">Activate</x-ui.dropdown-item>@endcan
                                @endif
                                @if ($user->status !== App\Modules\Core\Enums\UserStatus::Inactive)
                                    @can('deactivate', $user)<x-ui.dropdown-item icon="ban" wire:click="askStatus({{ $user->id }}, 'inactive')">Deactivate</x-ui.dropdown-item>@endcan
                                @endif
                                @if ($user->status !== App\Modules\Core\Enums\UserStatus::Suspended)
                                    @can('suspend', $user)<x-ui.dropdown-item icon="alert" :danger="true" wire:click="askStatus({{ $user->id }}, 'suspended')">Suspend</x-ui.dropdown-item>@endcan
                                @endif
                            </x-ui.dropdown>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9">
                        <x-ui.empty-state icon="users" title="No users found" :description="($search || $status || $role) ? 'Try changing or clearing the filters.' : 'Create the first user to get started.'" />
                    </td></tr>
                @endforelse
            </tbody>
        </x-ui.table>

        <x-ui.pagination :paginator="$users" noun="users" />
    </x-ui.card>

    <x-ui.confirm :show="(bool) $statusUser" title="Change account status" confirm="applyStatus" label="Confirm" :variant="$statusTo === 'suspended' ? 'danger' : 'primary'">
        @if ($statusUser)
            <p>Set <strong>{{ $statusUser->name }}</strong> to <strong>{{ strtolower(App\Modules\Core\Enums\UserStatus::from($statusTo)->label()) }}</strong>?</p>
            @if ($statusTo !== 'active')<p class="mt-2 text-muted">They will be signed out immediately and cannot sign in until reactivated.</p>@endif
        @endif
    </x-ui.confirm>
</div>
