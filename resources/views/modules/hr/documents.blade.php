<div>
    <x-ui.page-header title="Employee Documents" subtitle="Current documents across the employees you may see. Upload from an employee’s Documents tab."
        :breadcrumbs="['Home' => route('core.home'), 'Human Resources' => route('core.workspaces.show', 'hr'), 'Employee Documents' => null]" />
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search title or employee" /></div>
            <x-ui.filter-button :data="$builder" />
            @if ($search !== '' || $builder['chips'])<x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>@endif
            <x-ui.record-count :paginator="$page" noun="documents" />
        </div>
        <x-ui.filter-chips :data="$builder" />
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr><x-ui.th>Document</x-ui.th><x-ui.th>Employee</x-ui.th><x-ui.th>Type</x-ui.th><x-ui.th>Expiry</x-ui.th><x-ui.th>Uploaded</x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $d)
                    @php $state = $d->expiryState(); @endphp
                    <tr wire:key="d-{{ $d->id }}" class="hover:bg-surface-muted/60">
                        <td class="px-3 py-2"><a href="{{ route('hr.documents.download', $d) }}" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $d->title }}</a></td>
                        <td class="px-3 py-2"><a href="{{ route('hr.employees.show', $d->employee_id) }}" class="hover:text-brand hover:underline underline-offset-2">{{ $d->employee?->display_name }}</a></td>
                        <td class="px-3 py-2">{{ $d->type?->name }}</td>
                        <td class="px-3 py-2 whitespace-nowrap">{{ $d->expiry_date?->format('j M Y') ?? '—' }} @if ($state === 'expired')<x-ui.badge variant="danger">Expired</x-ui.badge>@elseif ($state === 'expiring')<x-ui.badge variant="warning">Expiring</x-ui.badge>@endif</td>
                        <td class="px-3 py-2 whitespace-nowrap text-xs text-muted">{{ $d->created_at->format('j M Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-ui.empty-state icon="clipboard" title="No documents" description="No document matches." /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="document" :count="false" :per-page="true" />
    </x-ui.card>
</div>
