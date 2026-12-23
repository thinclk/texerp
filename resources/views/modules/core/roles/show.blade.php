<div>
    <x-ui.page-header :title="$role->name" :subtitle="$role->description"
        :breadcrumbs="['Home' => route('core.home'), 'Roles' => route('core.roles.index'), $role->name => null]">
        <x-slot:actions>
            @if ($role->isProtected())<x-ui.badge variant="warning">Protected role</x-ui.badge>@endif
            @if ($tab === 'permissions' && $canAssign)
                <x-ui.button variant="primary" icon="check" wire:click="savePermissions" loading="savePermissions">Save permissions</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.tabs :tabs="['permissions' => 'Permissions', 'users' => 'Users ('.$userCount.')', 'details' => 'Details']" :active="$tab" />

    @if ($tab === 'permissions')
        @if ($role->isProtected())
            <x-ui.alert type="info" class="mb-3">The {{ $role->name }} role holds every permission implicitly, including any added in future. Its permissions cannot be edited.</x-ui.alert>
        @elseif (! $canAssign)
            <x-ui.alert type="warning" class="mb-3">You can view this role's permissions but not change them. Roles you hold yourself, or that grant permissions you lack, can only be changed by someone with wider access.</x-ui.alert>
        @endif

        @foreach ($catalog as $module => $m)
            @php $cols = App\Modules\Core\Support\PermissionCatalog::abilityColumns($module); @endphp
            <x-ui.card :padding="false" class="mb-4">
                <x-slot:actions>
                    @if ($canAssign)<x-ui.button size="sm" wire:click="toggleModule('{{ $module }}')">Select / clear all</x-ui.button>@endif
                </x-slot:actions>
                <x-slot:title>{{ $m['label'] }} module</x-slot:title>
                <x-ui.table>
                    <thead><tr>
                        <x-ui.th>Resource</x-ui.th>
                        @foreach ($cols as $label)<x-ui.th class="text-center">{{ $label }}</x-ui.th>@endforeach
                        @if ($canAssign)<x-ui.th class="text-center">Row</x-ui.th>@endif
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($m['resources'] as $resource => $r)
                            <tr wire:key="row-{{ $module }}-{{ $resource }}">
                                <td class="px-3 py-2 font-medium">{{ $r['label'] }}</td>
                                @foreach ($cols as $ability => $label)
                                    @php $perm = "$module.$resource.$ability"; @endphp
                                    <td class="px-3 py-2 text-center">
                                        @if (isset($r['abilities'][$ability]))
                                            @if ($role->isProtected())
                                                <x-ui.icon name="check" class="size-4 text-success" />
                                            @else
                                                <input type="checkbox" value="{{ $perm }}" wire:model="selected"
                                                       class="size-4 accent-[var(--tx-brand)]" aria-label="{{ App\Modules\Core\Support\PermissionCatalog::label($perm) }}"
                                                       @disabled(! $canAssign || ! in_array($perm, $grantable, true) || ! in_array($perm, $existing, true))>
                                            @endif
                                        @else
                                            <span class="text-line" aria-hidden="true">·</span>
                                        @endif
                                    </td>
                                @endforeach
                                @if ($canAssign)
                                    <td class="px-3 py-2 text-center"><x-ui.button variant="ghost" size="sm" wire:click="toggleResource('{{ $module }}', '{{ $resource }}')">All</x-ui.button></td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </x-ui.table>
            </x-ui.card>
        @endforeach
    @elseif ($tab === 'users')
        <x-ui.card :padding="false">
            <x-ui.table>
                <thead><tr><x-ui.th>Name</x-ui.th><x-ui.th>Username</x-ui.th><x-ui.th>Status</x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($users as $u)
                        <tr wire:key="ru-{{ $u->id }}">
                            <td class="px-3 py-2">@can('view', $u)<a href="{{ route('core.users.show', $u) }}" class="hover:text-brand hover:underline underline-offset-2">{{ $u->name }}</a>@else{{ $u->name }}@endcan</td>
                            <td class="px-3 py-2 text-muted">{{ $u->username }}</td>
                            <td class="px-3 py-2"><x-ui.status-badge :status="$u->status" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="3"><x-ui.empty-state icon="users" title="No users have this role" /></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
            <x-ui.pagination :paginator="$users" noun="users" />
        </x-ui.card>
    @else
        <x-ui.card title="Role details" class="max-w-xl">
            <form wire:submit="saveDetails" class="space-y-3">
                <x-form.field label="Name" name="name" required>
                    <x-form.input name="name" wire:model="name" :disabled="! $canUpdate || $role->isProtected()" required />
                </x-form.field>
                <x-form.field label="Description" name="description">
                    <x-form.input name="description" wire:model="description" :disabled="! $canUpdate" />
                </x-form.field>
                <div class="flex items-center gap-2">
                    @if ($canUpdate)<x-ui.button type="submit" variant="primary" loading="saveDetails">Save</x-ui.button>@endif
                    @if ($canDelete)<x-ui.button variant="danger" wire:click="askDelete" icon="trash">Delete role</x-ui.button>@endif
                </div>
                @if ($role->isProtected())<p class="text-xs text-muted">This protected role cannot be renamed or deleted.</p>@endif
            </form>
        </x-ui.card>
    @endif

    <x-ui.confirm :show="$confirmingDelete" title="Delete role" confirm="delete" label="Delete" variant="danger">
        <p>Delete the role <strong>{{ $role->name }}</strong>? This cannot be undone. A role that is still assigned to users cannot be deleted.</p>
    </x-ui.confirm>
</div>
