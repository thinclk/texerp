@php
    $hours = fn (?int $m) => $m === null ? '—' : App\Modules\HR\Support\ShiftMath::hours($m);
    $categories = App\Modules\Overtime\Models\OvertimeRule::CATEGORIES;
    $bulk = ($active === 'detected' && $can('submit')) ? 'submit' : (($active === 'pending' && $can('approve')) ? 'approve' : null);
@endphp
<div>
    <x-ui.page-header title="Overtime Management" subtitle="Extra time is only paid after someone approves it." :breadcrumbs="$breadcrumbs" />
    <x-ui.tabs :tabs="$tabs" :active="$active" />
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search employees" /></div>
            @if ($active === 'detected' && $can('detect'))
                <div class="w-40"><x-form.input name="from" type="date" wire:model="from" aria-label="Detect from" /></div>
                <div class="w-40"><x-form.input name="to" type="date" wire:model="to" aria-label="Detect to" /></div>
                <x-ui.button wire:click="detect" wire:loading.attr="disabled">Detect from attendance</x-ui.button>
                @error('to')<span class="text-sm text-danger">{{ $message }}</span>@enderror
            @endif
            @if ($bulk && $selected)<x-ui.button variant="primary" wire:click="bulk('{{ $bulk }}')" wire:confirm="{{ ucfirst($bulk) }} {{ count($selected) }} claim(s)?">{{ ucfirst($bulk) }} {{ count($selected) }} selected</x-ui.button>@endif
            <x-ui.record-count :paginator="$page" noun="claims" />
        </div>
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr>@if ($bulk)<x-ui.th><span class="sr-only">Select</span></x-ui.th>@endif<x-ui.th>Date</x-ui.th><x-ui.th>Employee</x-ui.th><x-ui.th>Category</x-ui.th><x-ui.th>Detected</x-ui.th><x-ui.th>Requested</x-ui.th><x-ui.th>Approved</x-ui.th><x-ui.th>Status</x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $c)
                    <tr wire:key="ot-{{ $c->id }}" class="hover:bg-surface-muted/60">
                        @if ($bulk)<td class="px-3 py-2"><input type="checkbox" value="{{ $c->id }}" wire:model.live="selected" aria-label="Select claim"></td>@endif
                        <td class="whitespace-nowrap px-3 py-2"><button type="button" wire:click="view({{ $c->id }})" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $c->date->format('j M Y') }}</button></td>
                        <td class="px-3 py-2">{{ $c->employee->display_name }} <span class="block font-mono text-xs text-muted">{{ $c->employee->employee_code }}</span></td>
                        <td class="px-3 py-2">{{ $categories[$c->category] }}@if (! $c->overtime_rule_id) <span class="block text-xs text-warning">No rule</span>@endif</td>
                        <td class="px-3 py-2">{{ $hours($c->detected_minutes) }}</td>
                        <td class="px-3 py-2">{{ $hours($c->requested_minutes) }}</td>
                        <td class="px-3 py-2">{{ $hours($c->approved_minutes) }}</td>
                        <td class="px-3 py-2"><x-ui.badge :variant="match ($c->status) { 'approved' => 'success', 'rejected' => 'danger', 'submitted' => 'warning', default => 'neutral' }">{{ $c::STATUSES[$c->status] }}</x-ui.badge>@if ($c->needs_review) <x-ui.badge variant="danger">Attendance changed</x-ui.badge>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-ui.empty-state icon="clock" title="No overtime here" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="claim" :count="false" />
    </x-ui.card>

    <x-ui.modal :show="$item !== null" title="Overtime claim" max-width="max-w-lg">
        @if ($item)
            <dl class="grid gap-3 sm:grid-cols-2">
                <div><dt class="text-xs text-muted">Employee</dt><dd>{{ $item->employee->label() }}</dd></div>
                <div><dt class="text-xs text-muted">Date and category</dt><dd>{{ $item->date->format('j M Y') }} · {{ $categories[$item->category] }}</dd></div>
                <div><dt class="text-xs text-muted">Recorded</dt><dd>IN {{ $item->record->first_in?->format('j M H:i') ?? '—' }}<br>OUT {{ $item->record->last_out?->format('j M H:i') ?? '—' }}</dd></div>
                <div><dt class="text-xs text-muted">Detected / requested / approved</dt><dd>{{ $hours($item->detected_minutes) }} / {{ $hours($item->requested_minutes) }} / {{ $hours($item->approved_minutes) }}</dd></div>
                <div><dt class="text-xs text-muted">Rule</dt><dd>{{ $item->rule_snapshot['code'] ?? 'No rule configured' }}{{ isset($item->rule_snapshot['multiplier']) ? ' · × '.$item->rule_snapshot['multiplier'] : ' · rate not confirmed' }}</dd></div>
                <div><dt class="text-xs text-muted">Status</dt><dd>{{ $item::STATUSES[$item->status] }}</dd></div>
                @if ($item->reason)<div class="sm:col-span-2"><dt class="text-xs text-muted">Reason</dt><dd>{{ $item->reason }}</dd></div>@endif
                <div class="sm:col-span-2"><dt class="text-xs text-muted">History</dt><dd>@foreach ($item->events as $e)<div class="text-xs">{{ $e->created_at->format('j M Y H:i') }} — {{ str_replace('_', ' ', $e->event) }}{{ $e->minutes !== null ? ' ('.$e->minutes.' min)' : '' }}{{ $e->user ? ' by '.$e->user->name : '' }}{{ $e->note ? ': '.$e->note : '' }}</div>@endforeach</dd></div>
            </dl>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <x-form.field label="Minutes" name="minutes"><x-form.input name="minutes" type="number" wire:model="minutes" /></x-form.field>
                <x-form.field label="Reason" name="reason" hint="Needed to adjust, reject or cancel."><x-form.input name="reason" wire:model="reason" /></x-form.field>
            </div>
        @endif
        <x-slot:footer>
            <x-ui.button wire:click="closeModal">Close</x-ui.button>
            @if ($item && $item->status !== 'cancelled' && $item->status !== 'rejected' && $can('cancel'))<x-ui.button wire:click="act('cancel')">Cancel claim</x-ui.button>@endif
            @if ($item && (in_array($item->status, ['detected', 'reviewed', 'rejected', 'cancelled']) || $item->needs_review) && $can('review'))<x-ui.button wire:click="act('review')">Save review</x-ui.button>@endif
            @if ($item && in_array($item->status, ['detected', 'reviewed']) && $can('submit'))<x-ui.button variant="primary" wire:click="act('submit')">Submit</x-ui.button>@endif
            @if ($item?->status === 'submitted' && $can('approve'))<x-ui.button wire:click="act('reject')">Reject</x-ui.button><x-ui.button variant="primary" wire:click="act('approve')">Approve</x-ui.button>@endif
        </x-slot:footer>
    </x-ui.modal>
</div>
