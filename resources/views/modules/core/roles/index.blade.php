<div>
    <x-ui.page-header title="Roles" :breadcrumbs="['Home' => route('core.home'), 'Administration' => route('core.workspaces.show', 'administration'), 'Roles' => null]">
        <x-slot:actions>
            @can('create', App\Modules\Core\Models\Role::class)
                <x-ui.button variant="primary" icon="plus" wire:click="openCreate">New Role</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search roles" /></div>
            <x-ui.filter-button :data="$builder" />
            @if ($search !== '' || $builder['chips'])<x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>@endif
            <x-ui.record-count :paginator="$roles" noun="roles" />
        </div>
        <x-ui.filter-chips :data="$builder" />
        <x-ui.table>
            <thead><tr>
                <x-ui.th>Role</x-ui.th><x-ui.th>Description</x-ui.th><x-ui.th class="text-right">Users</x-ui.th><x-ui.th class="text-right">Permissions</x-ui.th>
            </tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($roles as $role)
                    <tr wire:key="role-{{ $role->id }}" class="hover:bg-surface-muted/60">
                        <td class="px-3 py-2 font-medium">
                            <a href="{{ route('core.roles.show', $role) }}" class="hover:text-brand hover:underline underline-offset-2">{{ $role->name }}</a>
                            @if ($role->isProtected())<x-ui.badge variant="warning" class="ml-1">Protected</x-ui.badge>@endif
                        </td>
                        <td class="px-3 py-2 text-muted">{{ $role->description ?: '—' }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ $role->users_count }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ $role->isProtected() ? 'All' : $role->permissions_count }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4"><x-ui.empty-state icon="shield" title="No roles" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$roles" noun="roles" :per-page="true" />
    </x-ui.card>

    <x-ui.modal :show="$creating" title="New role">
        <form wire:submit="create" id="create-role" class="space-y-3">
            <x-form.field label="Name" name="name" required><x-form.input name="name" wire:model="name" required autofocus /></x-form.field>
            <x-form.field label="Description" name="description"><x-form.input name="description" wire:model="description" /></x-form.field>
            <p class="text-xs text-muted">New roles start with no permissions. Grant them on the role page.</p>
        </form>
        <x-slot:footer>
            <x-ui.button wire:click="closeModal">Cancel</x-ui.button>
            <x-ui.button type="submit" form="create-role" variant="primary" loading="create">Create role</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
