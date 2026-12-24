<div>
    <x-ui.page-header title="User Access" subtitle="Which business divisions and departments each user may work with."
        :breadcrumbs="['Home' => route('core.home'), 'Administration' => route('core.workspaces.show', 'administration'), 'User Access' => null]" />

    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search name or username" /></div>
            <x-ui.filter-button :data="$builder" />
            @if ($search !== '' || $builder['chips'])<x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>@endif
            <x-ui.record-count :paginator="$users" noun="users" />
        </div>
        <x-ui.filter-chips :data="$builder" />
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr><x-ui.th>User</x-ui.th><x-ui.th>Business divisions</x-ui.th><x-ui.th>Departments</x-ui.th><x-ui.th>Access</x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($users as $user)
                    @php $s = $summaries[$user->id]; @endphp
                    <tr wire:key="acc-{{ $user->id }}" class="hover:bg-surface-muted/60">
                        <td class="px-3 py-2"><a href="{{ route('core.users.show', ['user' => $user, 'tab' => 'access']) }}" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $user->name }}</a> <span class="text-muted">{{ '@'.$user->username }}</span></td>
                        <td class="px-3 py-2 text-muted">{{ $s['divisions'] }}</td>
                        <td class="px-3 py-2 text-muted">{{ $s['departments'] }}</td>
                        <td class="px-3 py-2"><x-ui.badge :variant="$s['restricted'] ? 'warning' : 'neutral'">{{ $s['super'] ? 'Super Administrator' : ($s['restricted'] ? 'Restricted' : 'Unrestricted') }}</x-ui.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="4"><x-ui.empty-state icon="users" title="No users found" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$users" noun="users" :count="false" :per-page="true" />
    </x-ui.card>
</div>
