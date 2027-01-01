<div>
    <x-ui.page-header title="Employee Check-ins" subtitle="Raw punches as received. They are never edited or deleted." :breadcrumbs="$breadcrumbs">
        <x-slot:actions>
            @if ($canManual)<x-ui.button variant="primary" icon="plus" wire:click="openNew">Manual check-in</x-ui.button>@endif
            @if ($canImport)<x-ui.button icon="inbox" :href="route('attendance.imports.index')">Import CSV</x-ui.button>@endif
            <x-ui.dropdown width="w-56">
                <x-slot:trigger><x-ui.button icon="dots" aria-label="More options" title="More options"><span class="sr-only">More options</span></x-ui.button></x-slot:trigger>
                <x-ui.dropdown-item icon="refresh" wire:click="$refresh">Refresh list</x-ui.dropdown-item>
                @if ($canRematch)<x-ui.dropdown-item icon="users" wire:click="rematch">Match unmatched again</x-ui.dropdown-item>@endif
            </x-ui.dropdown>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-72"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Employee, or exact device ID" /></div>
            <x-ui.filter-button :data="$builder" />
            @if ($search !== '' || $builder['chips'])<x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>@endif
            <x-ui.record-count :paginator="$page" noun="check-ins" />
        </div>
        <x-ui.filter-chips :data="$builder" />
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr><x-ui.th>Time</x-ui.th><x-ui.th>Employee</x-ui.th><x-ui.th>Device ID</x-ui.th><x-ui.th>Type</x-ui.th><x-ui.th>Source</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th>Detail</x-ui.th><x-ui.th><span class="sr-only">Actions</span></x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $p)
                    <tr wire:key="punch-{{ $p->id }}" class="hover:bg-surface-muted/60">
                        <td class="whitespace-nowrap px-3 py-2">{{ $p->occurred_at?->format('j M Y H:i:s') ?? $p->original_timestamp }}</td>
                        <td class="px-3 py-2">@if ($p->employee){{ $p->employee->display_name }} <span class="block font-mono text-xs text-muted">{{ $p->employee->employee_code }}</span>@else<span class="text-muted">—</span>@endif</td>
                        <td class="px-3 py-2 font-mono text-xs">{{ $p->external_identifier ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $p::TYPES[$p->punch_type] }}@if ($p->punch_type === 'unknown' && $p->original_punch_type) <span class="text-xs text-muted">({{ $p->original_punch_type }})</span>@endif</td>
                        <td class="px-3 py-2">{{ $p::SOURCES[$p->source_type] }}<span class="block text-xs text-muted">{{ $p->device?->name ?? ($p->source_type === 'manual' ? $p->creator?->name : '') }}</span></td>
                        <td class="px-3 py-2"><x-ui.badge :variant="match ($p->status) { 'matched' => 'success', 'unmatched' => 'warning', 'invalid' => 'danger', default => 'neutral' }">{{ $p::STATUSES[$p->status] }}</x-ui.badge></td>
                        <td class="px-3 py-2 text-xs">{{ $p->exclusion_reason ?? $p->reason ?? $p->status_reason }}</td>
                        <td class="px-3 py-2 text-right">@if ($canExclude)@if ($p->status === 'excluded')<x-ui.button size="sm" wire:click="restore({{ $p->id }})">Restore</x-ui.button>@else<x-ui.button size="sm" wire:click="askExclude({{ $p->id }})">Exclude</x-ui.button>@endif @endif </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-ui.empty-state icon="clipboard" title="No check-ins" description="Import a CSV file or add a manual check-in." /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="check-in" :count="false" :per-page="true" />
    </x-ui.card>

    <x-ui.modal :show="$creating" title="Manual check-in">
        <div class="space-y-3">
            <x-form.field label="Employee" name="form.employee_id" required><x-form.select create="employees" name="form.employee_id" wire:model="form.employee_id"><option value="">Select…</option>@foreach ($employees as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Date and time" name="form.occurred_at" required><x-form.input name="form.occurred_at" type="datetime-local" wire:model="form.occurred_at" /></x-form.field>
            <x-form.field label="Punch type" name="form.punch_type" required><x-form.select name="form.punch_type" wire:model="form.punch_type"><option value="in">IN</option><option value="out">OUT</option><option value="break_out">Break OUT</option><option value="break_in">Break IN</option></x-form.select></x-form.field>
            <x-form.field label="Reason" name="form.reason" required><x-form.input name="form.reason" wire:model="form.reason" /></x-form.field>
            <x-form.field label="Notes (optional)" name="form.notes"><x-form.input name="form.notes" wire:model="form.notes" /></x-form.field>
        </div>
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="save" loading="save">Add</x-ui.button></x-slot:footer>
    </x-ui.modal>
    <x-ui.modal :show="$excluding !== null" title="Exclude check-in from processing">
        <x-form.field label="Reason" name="reason" required><x-form.input name="reason" wire:model="reason" /></x-form.field>
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="exclude">Exclude</x-ui.button></x-slot:footer>
    </x-ui.modal>
</div>
