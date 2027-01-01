@php $variant = fn (string $s) => match ($s) { 'approved' => 'success', 'rejected' => 'danger', 'submitted' => 'warning', default => 'neutral' }; @endphp
<div>
    <x-ui.page-header title="Leave Management" subtitle="Request leave, approve it and look back at what was decided." :breadcrumbs="$breadcrumbs">
        <x-slot:actions>@if ($canCreate)<x-ui.button variant="primary" icon="plus" wire:click="openNew">New leave request</x-ui.button>@endif </x-slot:actions>
    </x-ui.page-header>
    <x-ui.tabs :tabs="$tabs" :active="$active" />
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search employees" /></div>
            <x-ui.record-count :paginator="$page" noun="requests" />
        </div>
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr><x-ui.th>Employee</x-ui.th><x-ui.th>Leave type</x-ui.th><x-ui.th>Period</x-ui.th><x-ui.th>Days</x-ui.th><x-ui.th>Status</x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $r)
                    <tr wire:key="leave-{{ $r->id }}" class="hover:bg-surface-muted/60">
                        <td class="px-3 py-2"><button type="button" wire:click="view({{ $r->id }})" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $r->employee->display_name }}</button> <span class="block font-mono text-xs text-muted">{{ $r->employee->employee_code }}</span></td>
                        <td class="px-3 py-2">{{ $r->type->name }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ $r->period() }}</td>
                        <td class="px-3 py-2">{{ $r->days }}</td>
                        <td class="px-3 py-2"><x-ui.badge :variant="$variant($r->status)">{{ $r::STATUSES[$r->status] }}</x-ui.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-ui.empty-state icon="clipboard" title="No leave requests here" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="request" :count="false" />
    </x-ui.card>

    <x-ui.modal :show="$creating" title="New leave request" max-width="max-w-lg">
        <div class="grid gap-3 sm:grid-cols-2">
            <x-form.field label="Employee" name="form.employee_id" required class="sm:col-span-2"><x-form.select create="employees" name="form.employee_id" wire:model="form.employee_id"><option value="">Select…</option>@foreach ($employees as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Leave type" name="form.leave_type_id" required class="sm:col-span-2"><x-form.select create="leave-types" name="form.leave_type_id" wire:model="form.leave_type_id"><option value="">Select…</option>@foreach ($types as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="From" name="form.from_date" required><x-form.input name="form.from_date" type="date" wire:model="form.from_date" /></x-form.field>
            <x-form.field label="To (optional)" name="form.to_date" hint="Leave empty for one day."><x-form.input name="form.to_date" type="date" wire:model="form.to_date" /></x-form.field>
            <x-form.field label="Half day (optional)" name="form.half" class="sm:col-span-2"><x-form.select name="form.half" wire:model="form.half"><option value="">Full day</option>@foreach (App\Modules\Leave\Models\LeaveRequest::HALVES as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Reason" name="form.reason" required class="sm:col-span-2"><x-form.input name="form.reason" wire:model="form.reason" /></x-form.field>
            <x-form.field label="Supporting document (optional)" name="form.document" class="sm:col-span-2" hint="PDF or image, up to 5 MB."><input type="file" wire:model="document" class="block w-full text-sm" accept=".pdf,.jpg,.jpeg,.png"></x-form.field>
        </div>
        <x-slot:footer>
            <x-ui.button wire:click="closeModal">Cancel</x-ui.button>
            <x-ui.button wire:click="save">Save draft</x-ui.button>
            <x-ui.button variant="primary" wire:click="save(true)">Save and submit</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal :show="$item !== null" title="Leave request" max-width="max-w-lg">
        @if ($item)
            <dl class="grid gap-3 sm:grid-cols-2">
                <div><dt class="text-xs text-muted">Employee</dt><dd>{{ $item->employee->label() }}</dd></div>
                <div><dt class="text-xs text-muted">Leave type</dt><dd>{{ $item->type->name }}</dd></div>
                <div><dt class="text-xs text-muted">Period</dt><dd>{{ $item->period() }} ({{ $item->days }} day(s))</dd></div>
                <div><dt class="text-xs text-muted">Balance now</dt><dd>{{ $item->type->requires_balance ? $balance : 'Not tracked' }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-xs text-muted">Reason</dt><dd>{{ $item->reason }}</dd></div>
                <div><dt class="text-xs text-muted">Status</dt><dd>{{ $item::STATUSES[$item->status] }}</dd></div>
                <div><dt class="text-xs text-muted">Entered by</dt><dd>{{ $item->requester?->name }}</dd></div>
                @if ($item->reviewer)<div class="sm:col-span-2"><dt class="text-xs text-muted">Decided by</dt><dd>{{ $item->reviewer->name }} · {{ $item->reviewed_at->format('j M Y H:i') }}{{ $item->review_note ? ' — '.$item->review_note : '' }}</dd></div>@endif
                @if ($item->cancel_reason)<div class="sm:col-span-2"><dt class="text-xs text-muted">Cancellation reason</dt><dd>{{ $item->cancel_reason }}</dd></div>@endif
                @if ($item->document_path)<div class="sm:col-span-2"><dt class="text-xs text-muted">Document</dt><dd><a class="text-brand hover:underline" href="{{ route('leave.documents.show', $item->id) }}">{{ $item->document_name }}</a></dd></div>@endif
            </dl>
            @if (($item->status === 'submitted' && $can('approve')) || ($item->status === 'approved' && $can('cancel')))
                <x-form.field label="Note or reason" name="review_note" class="mt-3" hint="Required to reject or cancel."><x-form.input name="review_note" wire:model="note" /></x-form.field>
                @error('cancel_reason')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
            @endif
            @foreach (['leave_type_id', 'from_date', 'to_date', 'form.leave_type_id', 'form.from_date', 'form.to_date'] as $field)@error($field)<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror @endforeach
        @endif
        <x-slot:footer>
            <x-ui.button wire:click="closeModal">Close</x-ui.button>
            @if ($item && in_array($item->status, ['draft', 'submitted']) && ($own($item) || $can('submit')))<x-ui.button wire:click="act('withdraw')">Withdraw</x-ui.button>@endif
            @if ($item?->status === 'draft' && ($own($item) || $can('submit')))<x-ui.button variant="primary" wire:click="act('submit')">Submit</x-ui.button>@endif
            @if ($item?->status === 'submitted' && $can('approve'))<x-ui.button wire:click="act('reject')">Reject</x-ui.button><x-ui.button variant="primary" wire:click="act('approve')">Approve</x-ui.button>@endif
            @if ($item?->status === 'approved' && $can('cancel'))<x-ui.button wire:click="act('cancel')">Cancel leave</x-ui.button>@endif
        </x-slot:footer>
    </x-ui.modal>
</div>
