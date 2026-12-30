<div>
    <x-ui.page-header title="Payroll Processing" subtitle="Generate a draft, fix what is blocked, then finalise. Finalised slips never change." :breadcrumbs="$breadcrumbs">
        <x-slot:actions>@if ($active === 'inputs' && auth()->user()->can('payroll.inputs.manage'))<x-ui.button variant="primary" icon="plus" wire:click="openInput">New item</x-ui.button>@endif </x-slot:actions>
    </x-ui.page-header>
    <x-ui.tabs :tabs="$tabs" :active="$active" />

    @if ($active === 'runs')
        @can('payroll.runs.generate')
            <x-ui.card class="mb-4">
                <div class="flex flex-wrap items-end gap-3">
                    <x-form.field label="Period ending in" name="month"><x-form.input name="month" type="month" wire:model="month" /></x-form.field>
                    <x-form.field label="Division" name="division"><x-form.select name="division" wire:model="division"><option value="">All I can access</option>@foreach ($divisions as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
                    <x-ui.button variant="primary" wire:click="generate" wire:loading.attr="disabled">Generate draft</x-ui.button>
                    <span wire:loading wire:target="generate" class="text-sm text-muted">Calculating…</span>
                </div>
            </x-ui.card>
        @endcan
        <x-ui.card :padding="false">
            <x-ui.table>
                <thead><tr><x-ui.th>Period</x-ui.th><x-ui.th>Division</x-ui.th><x-ui.th>Slips</x-ui.th><x-ui.th>Blocked</x-ui.th><x-ui.th>Status</x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($runs as $r)
                        <tr wire:key="run-{{ $r->id }}" class="hover:bg-surface-muted/60">
                            <td class="whitespace-nowrap px-3 py-2"><a class="font-medium hover:text-brand hover:underline underline-offset-2" href="{{ route('payroll.runs.show', $r) }}" wire:navigate>{{ $r->label() }}</a></td>
                            <td class="px-3 py-2">{{ $r->division?->name ?? 'All' }}</td>
                            <td class="px-3 py-2">{{ $r->slips_count }}</td>
                            <td class="px-3 py-2">{{ $r->blocked_count }}</td>
                            <td class="px-3 py-2"><x-ui.badge :variant="match ($r->status) { 'finalised' => 'success', 'reversed' => 'danger', default => 'warning' }">{{ $r::STATUSES[$r->status] }}</x-ui.badge></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty-state icon="wallet" title="No payroll yet" /></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
            <x-ui.pagination :paginator="$runs" noun="runs" />
        </x-ui.card>
    @else
        <x-ui.card :padding="false">
            <x-ui.table>
                <thead><tr><x-ui.th>Date</x-ui.th><x-ui.th>Employee</x-ui.th><x-ui.th>Item</x-ui.th><x-ui.th>Amount / quantity</x-ui.th><x-ui.th>Note</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th></x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($inputs as $i)
                        <tr wire:key="input-{{ $i->id }}">
                            <td class="whitespace-nowrap px-3 py-2">{{ $i->date->format('j M Y') }}</td>
                            <td class="px-3 py-2">{{ $i->employee->display_name }} <span class="block font-mono text-xs text-muted">{{ $i->employee->employee_code }}</span></td>
                            <td class="px-3 py-2">{{ $i::KINDS[$i->kind] }}{{ $i->component ? ': '.$i->component->name : '' }}</td>
                            <td class="px-3 py-2">{{ $i->kind === 'piece' ? (float) $i->quantity.' pieces' : number_format((float) $i->amount, 2) }}</td>
                            <td class="px-3 py-2">{{ $i->note }}</td>
                            <td class="px-3 py-2"><x-ui.badge :variant="match ($i->status) { 'approved' => 'success', 'cancelled' => 'neutral', default => 'warning' }">{{ $i->slip_id ? 'Paid through payroll' : ucfirst($i->status) }}</x-ui.badge></td>
                            <td class="whitespace-nowrap px-3 py-2 text-right">
                                @if ($i->status === 'pending' && auth()->user()->can('payroll.inputs.approve'))<x-ui.button size="sm" wire:click="decide({{ $i->id }}, 'approve')">Approve</x-ui.button>@endif
                                @if (! $i->slip_id && $i->status !== 'cancelled' && auth()->user()->can('payroll.inputs.manage'))<x-ui.button size="sm" variant="ghost" wire:click="decide({{ $i->id }}, 'cancel')">Cancel</x-ui.button>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-ui.empty-state title="No manual items" /></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
            <x-ui.pagination :paginator="$inputs" noun="items" />
        </x-ui.card>
    @endif

    <x-ui.modal :show="$adding" title="New earning, deduction or quantity" max-width="max-w-lg">
        <div class="grid gap-3 sm:grid-cols-2">
            <x-form.field label="Employee" name="form.employee_id" required class="sm:col-span-2"><x-form.select create="employees" name="form.employee_id" wire:model="form.employee_id"><option value="">Select…</option>@foreach ($employees as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Date" name="form.date" required hint="Decides the payroll period."><x-form.input name="form.date" type="date" wire:model="form.date" /></x-form.field>
            <x-form.field label="Kind" name="form.kind" required><x-form.select name="form.kind" wire:model.live="form.kind">@foreach (App\Modules\Payroll\Models\PayrollInput::KINDS as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</x-form.select></x-form.field>
            @if (in_array($form['kind'] ?? '', ['earning', 'deduction'], true))
                <x-form.field label="Component" name="form.salary_component_id" required class="sm:col-span-2"><x-form.select create="salary-components" name="form.salary_component_id" wire:model="form.salary_component_id"><option value="">Select…</option>@foreach ($components->where('classification', $form['kind']) as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</x-form.select></x-form.field>
            @endif
            @if (($form['kind'] ?? '') === 'piece')
                <x-form.field label="Quantity" name="form.quantity" required><x-form.input name="form.quantity" type="number" step="0.001" wire:model="form.quantity" /></x-form.field>
            @else
                <x-form.field label="Amount" name="form.amount" required><x-form.input name="form.amount" type="number" step="0.01" wire:model="form.amount" /></x-form.field>
            @endif
            <x-form.field label="Note" name="form.note" required class="sm:col-span-2"><x-form.input name="form.note" wire:model="form.note" /></x-form.field>
        </div>
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="saveInput">Record</x-ui.button></x-slot:footer>
    </x-ui.modal>
</div>
