<div>
    <x-ui.page-header title="Role Permissions" subtitle="Which role holds which permission. Edit permissions on each role's page."
        :breadcrumbs="['Home' => route('core.home'), 'Administration' => null, 'Role Permissions' => null]" />

    <x-ui.card :padding="false">
        <x-ui.table>
            <thead><tr>
                <x-ui.th>Permission</x-ui.th>
                @foreach ($roles as $role)
                    <x-ui.th class="text-center">
                        @if ($canViewRoles)<a href="{{ route('core.roles.show', $role) }}" class="hover:text-brand">{{ $role->name }}</a>@else{{ $role->name }}@endif
                    </x-ui.th>
                @endforeach
            </tr></thead>
            <tbody class="divide-y divide-line">
                @foreach ($catalog as $module => $m)
                    @foreach ($m['resources'] as $resource => $r)
                        <tr class="bg-surface-muted/50"><td colspan="{{ $roles->count() + 1 }}" class="px-3 py-1.5 text-xs font-semibold uppercase tracking-wide text-muted">{{ $m['label'] }} · {{ $r['label'] }}</td></tr>
                        @foreach ($r['abilities'] as $ability => $label)
                            @php $perm = "$module.$resource.$ability"; @endphp
                            <tr>
                                <td class="px-3 py-1.5"><span>{{ $label }}</span> <code class="ml-1 text-xs text-muted">{{ $perm }}</code></td>
                                @foreach ($roles as $role)
                                    <td class="px-3 py-1.5 text-center">
                                        @if ($role->isProtected() || $role->permissions->contains('name', $perm))
                                            <x-ui.icon name="check" class="size-4 text-success" /><span class="sr-only">Granted</span>
                                        @else
                                            <span class="text-line" aria-hidden="true">·</span><span class="sr-only">Not granted</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                @endforeach
            </tbody>
        </x-ui.table>
    </x-ui.card>
</div>
