<div>
    <x-ui.card title="Employee identifiers on this device" :padding="false">
        @if ($canMap)
            <div class="grid gap-3 border-b border-line p-3 text-sm sm:grid-cols-4">
                <x-form.field label="Employee" name="form.employee_id" required><x-form.select create="employees" name="form.employee_id" wire:model="form.employee_id"><option value="">Select…</option>@foreach ($employees as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
                <x-form.field label="Device identifier" name="form.identifier" required><x-form.input name="form.identifier" wire:model="form.identifier" autocomplete="off" /></x-form.field>
                <x-form.field label="Valid from (optional)" name="form.effective_from"><x-form.input name="form.effective_from" type="date" wire:model="form.effective_from" /></x-form.field>
                <div class="self-end"><x-ui.button icon="plus" wire:click="add" loading="add">Map</x-ui.button></div>
            </div>
        @endif
        <x-ui.table>
            <thead><tr><x-ui.th>Identifier</x-ui.th><x-ui.th>Employee</x-ui.th><x-ui.th>From</x-ui.th><x-ui.th>To</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th><span class="sr-only">Actions</span></x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $m)
                    <tr wire:key="map-{{ $m->id }}">
                        <td class="px-3 py-2 font-mono text-xs">{{ $m->identifier }}</td>
                        <td class="px-3 py-2">{{ $m->employee?->label() }}</td>
                        <td class="px-3 py-2">{{ $m->effective_from?->format('j M Y') ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $m->effective_to?->format('j M Y') ?? '—' }}</td>
                        <td class="px-3 py-2"><x-ui.badge :variant="$m->is_active ? 'success' : 'neutral'">{{ $m->is_active ? 'Active' : 'Ended' }}</x-ui.badge></td>
                        <td class="px-3 py-2 text-right">@if ($canMap && $m->is_active)<x-ui.button size="sm" wire:click="end({{ $m->id }})" wire:confirm="End this mapping today?">End</x-ui.button>@endif </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-ui.empty-state title="No identifiers mapped" description="Check-ins from this device stay unmatched until identifiers are mapped." /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="mappings" />
    </x-ui.card>
</div>
