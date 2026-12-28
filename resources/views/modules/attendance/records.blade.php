<div>
    <x-ui.page-header title="Daily Attendance" :breadcrumbs="$breadcrumbs">
        <x-slot:actions>
            @if (count($selected) && $canVerify)
                <x-ui.dropdown width="w-56">
                    <x-slot:trigger><x-ui.button icon="chevron-down">Actions ({{ count($selected) }})</x-ui.button></x-slot:trigger>
                    <x-ui.dropdown-item icon="check" wire:click="verify">Verify</x-ui.dropdown-item>
                    @if ($canOverride)<x-ui.dropdown-item icon="alert" wire:click="askOverride">Verify with override</x-ui.dropdown-item>@endif
                </x-ui.dropdown>
            @endif
            <x-ui.dropdown width="w-56">
                <x-slot:trigger><x-ui.button icon="dots" aria-label="More options" title="More options"><span class="sr-only">More options</span></x-ui.button></x-slot:trigger>
                <x-ui.dropdown-item icon="refresh" wire:click="$refresh">Refresh list</x-ui.dropdown-item>
                @if ($canProcess)<x-ui.dropdown-item icon="cog" :href="route('attendance.processing.index')">Process attendance</x-ui.dropdown-item>@endif
                <div class="border-t border-line px-3 py-2">
                    <p class="mb-1 text-xs font-semibold text-muted">Columns</p>
                    @foreach ($columnsAll as $key => $label)
                        <label class="flex items-center gap-2 py-0.5 text-sm"><input type="checkbox" wire:model.live="columns" value="{{ $key }}" class="size-4 accent-[var(--tx-brand)]"> {{ $label }}</label>
                    @endforeach
                </div>
            </x-ui.dropdown>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search name or code" /></div>
            <input type="date" wire:model.live="from" aria-label="From date" class="rounded border border-line bg-surface px-2 py-1.5 text-sm">
            <span class="text-muted">to</span>
            <input type="date" wire:model.live="to" aria-label="To date" class="rounded border border-line bg-surface px-2 py-1.5 text-sm">
            <x-ui.filter-button :data="$builder" />
            @if ($search !== '' || $builder['chips'])<x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>@endif
            <x-ui.record-count :paginator="$page" noun="records" />
        </div>
        <x-ui.filter-chips :data="$builder" />

        <x-ui.table wire:loading.class="opacity-60">
            <thead>
                <tr>
                    <x-ui.th class="w-10"><input type="checkbox" wire:model.live="selectPage" aria-label="Select all on this page" class="size-4 accent-[var(--tx-brand)]"></x-ui.th>
                    @if (count($selected))
                        <x-ui.th colspan="11" class="normal-case tracking-normal"><span class="flex items-center gap-3 text-xs font-semibold text-ink"><span>{{ count($selected) }} records selected</span><button type="button" wire:click="clearSelection" class="text-brand hover:underline underline-offset-2">Clear</button></span></x-ui.th>
                    @else
                        @foreach ($columnsAll as $key => $label)
                            @continue(! isset($visible[$key]))
                            @if (in_array($key, ['date', 'status', 'worked']))<x-ui.th :field="$key" :sort="$sort" :dir="$dir">{{ $label }}</x-ui.th>@else<x-ui.th>{{ $label }}</x-ui.th>@endif
                        @endforeach
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $r)
                    <tr wire:key="rec-{{ $r->id }}" class="hover:bg-surface-muted/60">
                        <td class="px-3 py-2"><input type="checkbox" wire:model.live="selected" value="{{ $r->id }}" aria-label="Select record" class="size-4 accent-[var(--tx-brand)]"></td>
                        @isset($visible['date'])<td class="whitespace-nowrap px-3 py-2"><a href="{{ route('attendance.records.show', $r->id) }}" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $r->date->format('D j M Y') }}</a></td>@endisset
                        @isset($visible['code'])<td class="px-3 py-2 font-mono text-xs">{{ $r->employee->employee_code }}</td>@endisset
                        @isset($visible['name'])<td class="px-3 py-2"><a href="{{ route('attendance.records.show', $r->id) }}" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $r->employee->display_name }}</a></td>@endisset
                        @isset($visible['shift'])<td class="px-3 py-2">{{ $r->shift_name ?? '—' }}</td>@endisset
                        @isset($visible['schedule'])<td class="whitespace-nowrap px-3 py-2 text-muted">{{ $r->starts_at ? $r->starts_at->format('H:i').' – '.$r->ends_at->format('H:i') : '—' }}</td>@endisset
                        @isset($visible['in'])<td class="px-3 py-2">{{ $r->first_in?->format('H:i') ?? '—' }}</td>@endisset
                        @isset($visible['out'])<td class="whitespace-nowrap px-3 py-2">{{ $r->last_out?->format('H:i') ?? '—' }}@if ($r->last_out && ! $r->last_out->isSameDay($r->date)) <span class="text-xs text-muted">+1</span>@endif</td>@endisset
                        @isset($visible['worked'])<td class="whitespace-nowrap px-3 py-2">{{ App\Modules\HR\Support\ShiftMath::hours($r->adjusted_minutes) }}</td>@endisset
                        @isset($visible['flags'])<td class="whitespace-nowrap px-3 py-2">@if ($r->is_late)<x-ui.badge variant="warning">Late {{ $r->late_minutes }}m</x-ui.badge>@endif @if ($r->is_early)<x-ui.badge variant="warning">Early {{ $r->early_minutes }}m</x-ui.badge>@endif</td>@endisset
                        @isset($visible['status'])<td class="px-3 py-2">@include('modules.attendance._badges', ['r' => $r])</td>@endisset
                        @isset($visible['review'])<td class="whitespace-nowrap px-3 py-2"><x-ui.badge :variant="$r->review_status === 'verified' ? 'success' : ($r->review_status === 'needs_review' ? 'warning' : 'neutral')">{{ $r::REVIEW[$r->review_status] }}</x-ui.badge>@if ($r->exception_codes) <span class="text-xs text-muted">{{ count($r->exception_codes) }} open</span>@endif</td>@endisset
                    </tr>
                @empty
                    <tr><td colspan="12"><x-ui.empty-state icon="clipboard" title="No attendance records" description="Nothing has been processed for this period, or the filters exclude everything." /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="record" :count="false" :per-page="true" />
    </x-ui.card>

    <x-ui.modal :show="$overriding" title="Verify with override">
        <p class="mb-3">Pending records and records with critical exceptions will be verified and locked. The reason is recorded.</p>
        <x-form.field label="Reason" name="overrideReason" required><x-form.input name="overrideReason" wire:model="overrideReason" /></x-form.field>
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="verify(true)">Verify {{ count($selected) }}</x-ui.button></x-slot:footer>
    </x-ui.modal>
</div>
