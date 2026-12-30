<div>
    @unless ($embedded)
    <x-ui.page-header title="Attendance Exceptions" subtitle="Reviewing an exception never changes check-ins or attendance figures." :breadcrumbs="$breadcrumbs" />
    @endunless
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search employees" /></div>
            <select wire:model.live="show" aria-label="Show" class="rounded border border-line bg-surface px-2 py-1.5 text-sm"><option value="unresolved">Open and under review</option><option value="all">All</option></select>
            <x-ui.filter-button :data="$builder" />
            @if ($search !== '' || $builder['chips'])<x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>@endif
            <x-ui.record-count :paginator="$page" noun="exceptions" />
        </div>
        <x-ui.filter-chips :data="$builder" />
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr><x-ui.th>Date</x-ui.th><x-ui.th>Employee</x-ui.th><x-ui.th>Type</x-ui.th><x-ui.th>Severity</x-ui.th><x-ui.th>Detail</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th><span class="sr-only">Actions</span></x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $x)
                    <tr wire:key="exc-{{ $x->id }}" class="hover:bg-surface-muted/60">
                        <td class="whitespace-nowrap px-3 py-2">@if ($x->attendance_record_id)<a href="{{ route('attendance.records.show', $x->attendance_record_id) }}" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $x->date->format('j M Y') }}</a>@else{{ $x->date->format('j M Y') }}@endif</td>
                        <td class="px-3 py-2">{{ $x->employee?->display_name ?? 'Unmatched' }} <span class="block font-mono text-xs text-muted">{{ $x->employee?->employee_code }}</span></td>
                        <td class="px-3 py-2">{{ $x::TYPES[$x->type] }}</td>
                        <td class="px-3 py-2"><x-ui.badge :variant="$x->severity === 'critical' ? 'danger' : 'warning'">{{ ucfirst($x->severity) }}</x-ui.badge></td>
                        <td class="px-3 py-2 text-xs">{{ $x->message }}@if ($x->note)<span class="block text-muted">Note: {{ $x->note }}</span>@endif</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ $x::STATUSES[$x->status] }}<span class="block text-xs text-muted">{{ $x->reviewer?->name }}</span></td>
                        <td class="px-3 py-2 text-right">@if ($canReview)<x-ui.button size="sm" wire:click="review({{ $x->id }})">Review</x-ui.button>@endif </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-ui.empty-state icon="check-circle" title="No exceptions" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="exception" :count="false" :per-page="true" />
    </x-ui.card>

    <x-ui.modal :show="$item !== null" title="Review exception">
        @if ($item)
            <p class="mb-3"><strong>{{ $item::TYPES[$item->type] }}</strong> · {{ $item->date->format('j M Y') }} · {{ $item->employee?->display_name ?? 'Unmatched' }}<br>{{ $item->message }}</p>
            <div class="space-y-3">
                <x-form.field label="Status" name="form.status" required><x-form.select name="form.status" wire:model="form.status">@foreach ($item::STATUSES as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</x-form.select></x-form.field>
                <x-form.field label="Reason / note" name="form.note" hint="Required to resolve or dismiss."><x-form.input name="form.note" wire:model="form.note" /></x-form.field>
            </div>
        @endif
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="save">Save</x-ui.button></x-slot:footer>
    </x-ui.modal>
</div>
