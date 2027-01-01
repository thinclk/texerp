@php $money = fn ($v) => number_format((float) $v, 2); @endphp
<div>
    <x-ui.page-header title="Advances & Loans" subtitle="Recovered through payroll. No accounting entries are made." :breadcrumbs="$breadcrumbs">
        <x-slot:actions>@if ($canManage)<x-ui.button variant="primary" icon="plus" wire:click="openNew">New advance or loan</x-ui.button>@endif </x-slot:actions>
    </x-ui.page-header>
    <x-ui.card :padding="false">
        <x-ui.table>
            <thead><tr><x-ui.th>Employee</x-ui.th><x-ui.th>Type</x-ui.th><x-ui.th>Issued</x-ui.th><x-ui.th>Amount</x-ui.th><x-ui.th>Instalment</x-ui.th><x-ui.th>Balance</x-ui.th><x-ui.th>Status</x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $l)
                    <tr wire:key="loan-{{ $l->id }}" class="hover:bg-surface-muted/60">
                        <td class="px-3 py-2"><button type="button" wire:click="view({{ $l->id }})" class="font-medium hover:text-brand hover:underline">{{ $l->employee->display_name }}</button> <span class="block font-mono text-xs text-muted">{{ $l->employee->employee_code }}</span></td>
                        <td class="px-3 py-2">{{ $l::TYPES[$l->type] }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ $l->issue_date->format('j M Y') }}</td>
                        <td class="px-3 py-2 tabular-nums">{{ $money($l->principal) }}</td>
                        <td class="px-3 py-2 tabular-nums">{{ $money($l->installment) }}</td>
                        <td class="px-3 py-2 tabular-nums">{{ $money($l->principal - $l->entries_sum_amount) }}</td>
                        <td class="px-3 py-2"><x-ui.badge :variant="$l->status === 'active' ? 'warning' : 'neutral'">{{ $l::STATUSES[$l->status] }}</x-ui.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-ui.empty-state icon="wallet" title="No advances or loans" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="records" />
    </x-ui.card>

    <x-ui.modal :show="$issuing" title="New advance or loan" max-width="max-w-lg">
        <div class="grid gap-3 sm:grid-cols-2">
            <x-form.field label="Employee" name="form.employee_id" required class="sm:col-span-2"><x-form.select create="employees" name="form.employee_id" wire:model="form.employee_id"><option value="">Select…</option>@foreach ($employees as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Type" name="form.type" required><x-form.select name="form.type" wire:model="form.type">@foreach (App\Modules\Payroll\Models\Loan::TYPES as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Amount" name="form.principal" required><x-form.input name="form.principal" type="number" step="0.01" wire:model="form.principal" /></x-form.field>
            <x-form.field label="Instalment each period" name="form.installment" required><x-form.input name="form.installment" type="number" step="0.01" wire:model="form.installment" /></x-form.field>
            <x-form.field label="Issued on" name="form.issue_date" required><x-form.input name="form.issue_date" type="date" wire:model="form.issue_date" /></x-form.field>
            <x-form.field label="Recover from" name="form.deduct_from" required><x-form.input name="form.deduct_from" type="date" wire:model="form.deduct_from" /></x-form.field>
            <x-form.field label="Note (optional)" name="form.note"><x-form.input name="form.note" wire:model="form.note" /></x-form.field>
        </div>
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="save">Record</x-ui.button></x-slot:footer>
    </x-ui.modal>

    <x-ui.modal :show="$item !== null" title="Advance or loan" max-width="max-w-lg">
        @if ($item)
            <p class="font-medium">{{ $item->employee->label() }} · {{ $item::TYPES[$item->type] }}</p>
            <p class="text-sm text-muted">Balance {{ $money($item->balance()) }} of {{ $money($item->principal) }}</p>
            <ul class="mt-3 divide-y divide-line text-sm">
                @forelse ($item->entries as $e)<li class="flex justify-between py-1"><span>{{ $e->entry_date->format('j M Y') }} · {{ ucfirst($e->kind) }} {{ $e->note }}</span><span class="tabular-nums">{{ $money($e->amount) }}</span></li>@empty<li class="py-1 text-muted">Nothing recovered yet.</li>@endforelse
            </ul>
            @if ($canManage && $item->status === 'active')
                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                    <x-form.field label="Reduce balance by" name="amount"><x-form.input name="amount" type="number" step="0.01" wire:model="amount" /></x-form.field>
                    <x-form.field label="Reason" name="note" class="sm:col-span-2"><x-form.input name="note" wire:model="note" /></x-form.field>
                    <x-form.field label="Instalment" name="installment"><x-form.input name="installment" type="number" step="0.01" wire:model="installment" /></x-form.field>
                </div>
            @endif
        @endif
        <x-slot:footer>
            <x-ui.button wire:click="closeModal">Close</x-ui.button>
            @if ($item && $canManage && $item->status === 'active')
                <x-ui.button wire:click="act('cancel')">Cancel</x-ui.button>
                <x-ui.button wire:click="act('reschedule')">Change instalment</x-ui.button>
                <x-ui.button variant="primary" wire:click="act('adjust')">Adjust balance</x-ui.button>
            @endif
        </x-slot:footer>
    </x-ui.modal>
</div>
