@php $money = fn ($v) => number_format((float) $v, 2); @endphp
<div>
    <x-ui.page-header :title="'Payroll '.$run->label()" :subtitle="($run->division?->name ?? 'All divisions').' · '.$run::STATUSES[$run->status].($run->reversal_reason ? ': '.$run->reversal_reason : '')" :breadcrumbs="$breadcrumbs">
        <x-slot:actions>
            @if ($run->status === 'draft' && $can('generate'))<x-ui.button wire:click="regenerate" wire:loading.attr="disabled">Recalculate</x-ui.button>@endif
            @if ($run->status === 'draft' && $can('finalise'))<x-ui.button variant="primary" wire:click="finalise" wire:confirm="Finalise this payroll? Salary slips cannot be edited afterwards." :disabled="$totals['Blocked'] > 0 || $totals['Slips'] === 0">Finalise</x-ui.button>@endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
        @foreach ($totals as $label => $value)<x-workspace.stat :label="$label" :value="$value" />@endforeach
    </div>

    <x-ui.card :padding="false">
        @if ($run->status === 'finalised' && ($can('pay') || $can('reverse')))
            <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
                @if ($can('pay'))
                    <div class="w-full sm:w-56"><x-form.input name="reference" wire:model="reference" placeholder="Payment reference" aria-label="Payment reference" /></div>
                    <x-ui.button wire:click="pay">Record payment for selected</x-ui.button>
                @endif
                @if ($can('reverse'))
                    <div class="w-full sm:ml-auto sm:w-56"><x-form.input name="reason" wire:model="reason" placeholder="Reason for reversal" aria-label="Reason for reversal" /></div>
                    <x-ui.button wire:click="reverse" wire:confirm="Reverse this whole payroll?">Reverse</x-ui.button>
                @endif
                @error('reference')<p class="w-full text-sm text-danger">{{ $message }}</p>@enderror
                @error('reason')<p class="w-full text-sm text-danger">{{ $message }}</p>@enderror
            </div>
        @endif
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr>@if ($run->status === 'finalised' && $can('pay'))<x-ui.th><span class="sr-only">Select</span></x-ui.th>@endif<x-ui.th>Employee</x-ui.th><x-ui.th>Gross</x-ui.th><x-ui.th>Deductions</x-ui.th><x-ui.th>Net</x-ui.th><x-ui.th>Checks</x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $s)
                    <tr wire:key="slip-{{ $s->id }}" class="hover:bg-surface-muted/60">
                        @if ($run->status === 'finalised' && $can('pay'))<td class="px-3 py-2">@if (! $s->paid_at)<input type="checkbox" value="{{ $s->id }}" wire:model="selected" aria-label="Select slip">@endif</td>@endif
                        <td class="px-3 py-2"><button type="button" wire:click="view({{ $s->id }})" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $s->employee->display_name }}</button> <span class="block font-mono text-xs text-muted">{{ $s->employee->employee_code }}</span></td>
                        <td class="px-3 py-2 tabular-nums">{{ $money($s->gross) }}</td>
                        <td class="px-3 py-2 tabular-nums">{{ $money($s->deductions) }}</td>
                        <td class="px-3 py-2 font-medium tabular-nums">{{ $money($s->net) }}</td>
                        <td class="px-3 py-2">
                            @if ($s->blockers)<x-ui.badge variant="danger">{{ count($s->blockers) }} blocking</x-ui.badge>@endif
                            @if ($s->warnings)<x-ui.badge variant="warning">{{ count($s->warnings) }} warning(s)</x-ui.badge>@endif
                            @if (! $s->blockers && ! $s->warnings)<x-ui.badge variant="success">Clear</x-ui.badge>@endif
                            @if ($s->paid_at)<x-ui.badge variant="success">Paid</x-ui.badge>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-ui.empty-state icon="users" title="No salary slips in this payroll" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="slips" />
    </x-ui.card>

    <x-ui.modal :show="$item !== null" title="Salary slip" max-width="max-w-2xl">
        @if ($item)
            <p class="mb-3 font-medium">{{ $item->employee->label() }} <span class="text-sm font-normal text-muted">· {{ $item->salary_type }}</span></p>
            @foreach ($item->blockers as $b)<p class="text-sm text-danger">• {{ $b }}</p>@endforeach
            @foreach ($item->warnings as $w)<p class="text-sm text-warning">• {{ $w }}</p>@endforeach
            <x-ui.table class="mt-3">
                <thead><tr><x-ui.th>Item</x-ui.th><x-ui.th>How it was worked out</x-ui.th><x-ui.th>Amount</x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @foreach ($item->lines as $l)
                        <tr><td class="px-3 py-1.5">{{ $l->name }} <span class="block text-xs text-muted">{{ ['earning' => 'Earning', 'deduction' => 'Deduction', 'employer' => 'Employer contribution', 'information' => 'Information'][$l->category] }}</span></td><td class="px-3 py-1.5 text-xs text-muted">{{ $l->calculation }}</td><td class="px-3 py-1.5 text-right tabular-nums">{{ $money($l->amount) }}</td></tr>
                    @endforeach
                </tbody>
            </x-ui.table>
            <dl class="mt-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-3">
                @foreach (['Gross' => $item->gross, 'Deductions' => $item->deductions, 'Net pay' => $item->net, 'Employer contributions' => $item->employer, 'Total employer cost' => $item->cost] as $l => $v)<div><dt class="text-xs text-muted">{{ $l }}</dt><dd class="font-medium tabular-nums">{{ $money($v) }}</dd></div>@endforeach
            </dl>
            <div class="mt-4 border-t border-line pt-3">
                <p class="mb-2 text-sm font-medium">Cost by division (%)</p>
                <div class="flex flex-wrap items-end gap-3">
                    @foreach ($divisions as $id => $name)
                        <label class="text-xs text-muted">{{ $name }}<input type="number" step="0.01" min="0" max="100" wire:model="allocation.{{ $id }}" @disabled($run->status !== 'draft' || ! $can('adjust')) class="mt-1 block w-24 rounded-md border border-line bg-surface px-2 py-1 text-sm text-ink"></label>
                    @endforeach
                    @if ($run->status === 'draft' && $can('adjust'))<x-ui.button size="sm" wire:click="saveAllocation">Save allocation</x-ui.button>@endif
                </div>
                @error('allocation')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
            </div>
        @endif
        <x-slot:footer>
            <x-ui.button wire:click="closeModal">Close</x-ui.button>
            @if ($item && $run->status === 'draft' && $can('generate'))<x-ui.button wire:click="remove({{ $item->id }})">Remove from draft</x-ui.button>@endif
            @if ($item && auth()->user()->can('payroll.slips.view'))<x-ui.button variant="primary" :href="route('payroll.slips.show', $item->id)" target="_blank">Printable slip</x-ui.button>@endif
        </x-slot:footer>
    </x-ui.modal>
</div>
