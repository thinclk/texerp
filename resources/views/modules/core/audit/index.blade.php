<div>
    <x-ui.page-header title="Activity Log" subtitle="A permanent record of sign-ins, account and access changes."
        :breadcrumbs="['Home' => route('core.home'), 'Administration' => route('core.workspaces.show', 'administration'), 'Activity Log' => null]" />

    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search event, person, IP" /></div>
            <x-form.select name="event" wire:model.live="event" class="!w-auto" aria-label="Filter by event">
                <option value="">All events</option>
                @foreach ($events as $e)<option value="{{ $e }}">{{ $e }}</option>@endforeach
            </x-form.select>
            <label class="flex items-center gap-1 text-sm text-muted">From <x-form.input name="from" type="date" wire:model.live="from" class="!w-auto" /></label>
            <label class="flex items-center gap-1 text-sm text-muted">To <x-form.input name="to" type="date" wire:model.live="to" class="!w-auto" /></label>
            @if ($search !== '' || $event !== '' || $from !== '' || $to !== '')
                <x-ui.button variant="ghost" size="sm" icon="x" wire:click="clearFilters">Clear</x-ui.button>
            @endif
            <x-ui.record-count :paginator="$logs" noun="events" />
        </div>

        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr>
                <x-ui.th>When</x-ui.th><x-ui.th>Event</x-ui.th><x-ui.th>By</x-ui.th><x-ui.th>Subject</x-ui.th><x-ui.th>IP address</x-ui.th><x-ui.th class="w-10"><span class="sr-only">Details</span></x-ui.th>
            </tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($logs as $log)
                    <tr wire:key="log-{{ $log->id }}" class="hover:bg-surface-muted/60">
                        <td class="whitespace-nowrap px-3 py-2 text-muted">{{ $log->created_at->format('j M Y H:i:s') }}</td>
                        <td class="px-3 py-2"><x-ui.badge>{{ $log->event }}</x-ui.badge></td>
                        <td class="px-3 py-2">{{ $log->user?->name ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $log->entity_label ?: ($log->entity_type ? $log->entity_type.' #'.$log->entity_id : '—') }}</td>
                        <td class="px-3 py-2 text-muted">{{ $log->ip_address ?? '—' }}</td>
                        <td class="px-3 py-2 text-right"><x-ui.icon-button icon="eye" label="View details" wire:click="view({{ $log->id }})" /></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-ui.empty-state icon="clipboard" title="No activity found" description="Nothing matches the current filters." /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$logs" noun="events" :count="false" :per-page="true" />
    </x-ui.card>

    <x-ui.modal :show="(bool) $entry" title="Event details" max-width="max-w-2xl">
        @if ($entry)
            <dl class="mb-3 grid gap-x-6 gap-y-2 sm:grid-cols-2">
                <div><dt class="text-xs text-muted">Event</dt><dd>{{ $entry->event }}</dd></div>
                <div><dt class="text-xs text-muted">When</dt><dd>{{ $entry->created_at->format('j M Y H:i:s') }}</dd></div>
                <div><dt class="text-xs text-muted">By</dt><dd>{{ $entry->user ? $entry->user->name.' (@'.$entry->user->username.')' : '—' }}</dd></div>
                <div><dt class="text-xs text-muted">Subject</dt><dd>{{ $entry->entity_type ? $entry->entity_type.' #'.$entry->entity_id : '—' }} {{ $entry->entity_label }}</dd></div>
                <div><dt class="text-xs text-muted">IP address</dt><dd>{{ $entry->ip_address ?? '—' }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-xs text-muted">Browser</dt><dd class="break-all">{{ $entry->user_agent ?? '—' }}</dd></div>
            </dl>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach (['Before' => $entry->old_values, 'After' => $entry->new_values] as $heading => $values)
                    <div>
                        <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-muted">{{ $heading }}</p>
                        @if ($values)
                            <dl class="space-y-1 rounded border border-line bg-surface-muted p-2 text-xs">
                                @foreach ($values as $key => $value)
                                    <div class="flex gap-2"><dt class="shrink-0 text-muted">{{ $key }}</dt><dd class="break-all">{{ is_array($value) ? json_encode($value) : (is_bool($value) ? ($value ? 'true' : 'false') : ($value ?? 'null')) }}</dd></div>
                                @endforeach
                            </dl>
                        @else
                            <p class="text-xs text-muted">—</p>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </x-ui.modal>
</div>
