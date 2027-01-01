@php $at = fn ($d) => $d?->format('j M H:i') ?? '—'; $classes = App\Modules\Attendance\Models\Record::CLASSIFICATIONS; @endphp
<div>
    @if ($embedded)
        <div class="mb-3 flex justify-end">@if ($canCreate)<x-ui.button variant="primary" icon="plus" wire:click="openNew">New correction</x-ui.button>@endif </div>
    @else
    <x-ui.page-header title="Attendance Corrections" subtitle="Approved corrections are applied on top of the raw check-ins, which never change." :breadcrumbs="$breadcrumbs">
        <x-slot:actions>@if ($canCreate)<x-ui.button variant="primary" icon="plus" wire:click="openNew">New correction</x-ui.button>@endif </x-slot:actions>
    </x-ui.page-header>
    @endif
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search employees" /></div>
            <x-ui.filter-button :data="$builder" />
            @if ($search !== '' || $builder['chips'])<x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>@endif
            <x-ui.record-count :paginator="$page" noun="corrections" />
        </div>
        <x-ui.filter-chips :data="$builder" />
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr><x-ui.th>Date</x-ui.th><x-ui.th>Employee</x-ui.th><x-ui.th>Type</x-ui.th><x-ui.th>Reason</x-ui.th><x-ui.th>Requested by</x-ui.th><x-ui.th>Status</x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $c)
                    <tr wire:key="cor-{{ $c->id }}" class="hover:bg-surface-muted/60">
                        <td class="whitespace-nowrap px-3 py-2"><button type="button" wire:click="view({{ $c->id }})" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $c->date->format('j M Y') }}</button></td>
                        <td class="px-3 py-2">{{ $c->employee->display_name }} <span class="block font-mono text-xs text-muted">{{ $c->employee->employee_code }}</span></td>
                        <td class="px-3 py-2">{{ $c::TYPES[$c->type] }}</td>
                        <td class="px-3 py-2">{{ $c->reason }}</td>
                        <td class="px-3 py-2">{{ $c->requester?->name }}</td>
                        <td class="px-3 py-2"><x-ui.badge :variant="match ($c->status) { 'approved' => 'success', 'rejected' => 'danger', 'submitted' => 'warning', default => 'neutral' }">{{ $c::STATUSES[$c->status] }}</x-ui.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-ui.empty-state icon="pencil" title="No correction requests" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="correction" :count="false" :per-page="true" />
    </x-ui.card>

    <x-ui.modal :show="$creating" title="New correction request" max-width="max-w-lg">
        <div class="grid gap-3 sm:grid-cols-2">
            <x-form.field label="Employee" name="form.employee_id" required class="sm:col-span-2"><x-form.select create="employees" name="form.employee_id" wire:model="form.employee_id"><option value="">Select…</option>@foreach ($employees as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Attendance date" name="form.date" required hint="For a night shift, the date it starts."><x-form.input name="form.date" type="date" wire:model="form.date" /></x-form.field>
            <x-form.field label="Correction type" name="form.type" required><x-form.select name="form.type" wire:model.live="form.type">@foreach (App\Modules\Attendance\Models\Correction::TYPES as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</x-form.select></x-form.field>
            @if (($form['type'] ?? 'times') === 'times')
                <x-form.field label="Correct IN" name="form.proposed_in"><x-form.input name="form.proposed_in" type="datetime-local" wire:model="form.proposed_in" /></x-form.field>
                <x-form.field label="Correct OUT" name="form.proposed_out"><x-form.input name="form.proposed_out" type="datetime-local" wire:model="form.proposed_out" /></x-form.field>
            @else
                <x-form.field label="Classification" name="form.proposed_classification" required class="sm:col-span-2"><x-form.select name="form.proposed_classification" wire:model="form.proposed_classification"><option value="">Select…</option>@foreach (App\Modules\Attendance\Models\Correction::CLASSIFICATIONS as $v)<option value="{{ $v }}">{{ $classes[$v] }}</option>@endforeach</x-form.select></x-form.field>
            @endif
            <x-form.field label="Reason" name="form.reason" required class="sm:col-span-2"><x-form.input name="form.reason" wire:model="form.reason" /></x-form.field>
            <x-form.field label="Notes (optional)" name="form.notes" class="sm:col-span-2"><x-form.input name="form.notes" wire:model="form.notes" /></x-form.field>
        </div>
        <x-slot:footer>
            <x-ui.button wire:click="closeModal">Cancel</x-ui.button>
            <x-ui.button wire:click="save">Save draft</x-ui.button>
            @if ($canSubmit)<x-ui.button variant="primary" wire:click="save(true)">Save and submit</x-ui.button>@endif
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal :show="$item !== null" title="Correction request" max-width="max-w-lg">
        @if ($item)
            <dl class="grid gap-3 sm:grid-cols-2">
                <div><dt class="text-xs text-muted">Employee</dt><dd>{{ $item->employee->label() }}</dd></div>
                <div><dt class="text-xs text-muted">Date</dt><dd>{{ $item->date->format('j M Y') }}</dd></div>
                <div><dt class="text-xs text-muted">Original when requested</dt><dd>@if ($item->original)IN {{ $item->original['first_in'] ?? '—' }}<br>OUT {{ $item->original['last_out'] ?? '—' }}<br>{{ $classes[$item->original['classification']] ?? '' }}@else Not processed @endif</dd></div>
                <div><dt class="text-xs text-muted">{{ $item->status === 'approved' ? 'Approved values' : 'Proposed' }}</dt><dd>@if ($item->type === 'times')IN {{ $at($item->proposed_in) }}<br>OUT {{ $at($item->proposed_out) }}@else{{ $classes[$item->proposed_classification] }}@endif</dd></div>
                <div class="sm:col-span-2"><dt class="text-xs text-muted">Reason</dt><dd>{{ $item->reason }}{{ $item->notes ? ' — '.$item->notes : '' }}</dd></div>
                <div><dt class="text-xs text-muted">Status</dt><dd>{{ $item::STATUSES[$item->status] }}</dd></div>
                <div><dt class="text-xs text-muted">Requested by</dt><dd>{{ $item->requester?->name }}</dd></div>
                @if ($item->reviewer)<div><dt class="text-xs text-muted">Reviewed by</dt><dd>{{ $item->reviewer->name }} · {{ $item->reviewed_at->format('j M Y H:i') }}</dd></div>@endif
                @if ($item->rejection_reason)<div class="sm:col-span-2"><dt class="text-xs text-muted">Rejection reason</dt><dd>{{ $item->rejection_reason }}</dd></div>@endif
            </dl>
            @if ($item->status === 'submitted' && $canApprove)
                <x-form.field label="Rejection reason (to reject)" name="rejection_reason" class="mt-3"><x-form.input name="rejection_reason" wire:model="rejection" /></x-form.field>
            @endif
        @endif
        <x-slot:footer>
            <x-ui.button wire:click="closeModal">Close</x-ui.button>
            @if ($item && in_array($item->status, ['draft', 'submitted']))<x-ui.button wire:click="act('cancel')">Cancel request</x-ui.button>@endif
            @if ($item?->status === 'draft' && $canSubmit)<x-ui.button variant="primary" wire:click="act('submit')">Submit</x-ui.button>@endif
            @if ($item?->status === 'submitted' && $canApprove)<x-ui.button wire:click="act('reject')">Reject</x-ui.button><x-ui.button variant="primary" wire:click="act('approve')">Approve</x-ui.button>@endif
        </x-slot:footer>
    </x-ui.modal>
</div>
