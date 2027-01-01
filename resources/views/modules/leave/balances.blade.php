<div>
    <x-ui.page-header title="Leave Calendar & Balances" :breadcrumbs="$breadcrumbs">
        <x-slot:actions>@if ($canManage)<x-ui.button variant="primary" icon="plus" wire:click="openEntry">New balance entry</x-ui.button>@endif </x-slot:actions>
    </x-ui.page-header>
    <x-ui.tabs :tabs="['balances' => 'Balances', 'calendar' => 'Calendar']" :active="$tab === 'calendar' ? 'calendar' : 'balances'" />
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search employees" /></div>
            @if ($tab === 'calendar')
                <div class="w-44"><x-form.input name="month" type="month" wire:model.live="month" aria-label="Month" /></div>
            @else
                <div class="w-28"><x-form.input name="year" type="number" wire:model.live.debounce.400ms="year" aria-label="Leave year" /></div>
                <span class="text-sm text-muted">{{ $yearBounds[0]->format('j M Y') }} – {{ $yearBounds[1]->format('j M Y') }}</span>
                <x-ui.record-count :paginator="$page" noun="employees" />
            @endif
        </div>

        @if ($tab === 'calendar')
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs">
                    <thead><tr><th class="px-3 py-2 text-left font-medium text-muted">Employee</th>@foreach ($days as $d)<th class="px-1 py-2 text-center font-medium text-muted">{{ $d->format('j') }}<span class="block">{{ substr($d->format('D'), 0, 2) }}</span></th>@endforeach</tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($calendar as $id => $row)
                            <tr wire:key="cal-{{ $id }}"><td class="whitespace-nowrap px-3 py-2">{{ $row['name'] }}</td>
                                @foreach ($days as $d)
                                    @php $cell = $row['days'][$d->toDateString()] ?? null; @endphp
                                    <td class="px-0.5 py-1 text-center">@if ($cell)<span title="{{ $cell['title'] }}" @class(['inline-block rounded px-1 py-0.5 font-medium', 'bg-success/15 text-success' => $cell['approved'], 'border border-dashed border-line text-muted' => ! $cell['approved']])>{{ substr($cell['code'], 0, 2) }}</span>@endif</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($days) + 1 }}"><x-ui.empty-state icon="calendar" title="No leave in this month" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="border-t border-line p-3 text-xs text-muted">Solid: approved. Outlined: waiting for approval.</p>
        @else
            @if ($canManage)
                <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
                    <div class="w-48"><x-form.select name="bulkType" wire:model="bulkType" aria-label="Leave type"><option value="">Leave type…</option>@foreach ($types as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></div>
                    <x-ui.button size="sm" wire:click="bulk('grant')" wire:confirm="Grant the configured entitlement for this leave year?">Grant entitlement</x-ui.button>
                    <x-ui.button size="sm" wire:click="bulk('close')" wire:confirm="Close this leave year? Unused days beyond the carry-forward limit expire.">Close year</x-ui.button>
                    <x-ui.button size="sm" wire:click="bulk('expire')" wire:confirm="Expire carried-forward days that are past their date?">Expire carried days</x-ui.button>
                </div>
            @endif
            <x-ui.table wire:loading.class="opacity-60">
                <thead><tr><x-ui.th>Employee</x-ui.th>@foreach ($types as $n)<x-ui.th>{{ $n }}</x-ui.th>@endforeach</tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($page as $e)
                        <tr wire:key="bal-{{ $e->id }}" class="hover:bg-surface-muted/60">
                            <td class="px-3 py-2"><button type="button" wire:click="showHistory({{ $e->id }})" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $e->display_name }}</button> <span class="block font-mono text-xs text-muted">{{ $e->employee_code }}</span></td>
                            @foreach ($types as $typeId => $n)<td class="px-3 py-2">{{ isset($balances[$e->id][$typeId]) ? (float) $balances[$e->id][$typeId] : '—' }}</td>@endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($types) + 1 }}"><x-ui.empty-state icon="users" title="No employees" /></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
            <x-ui.pagination :paginator="$page" noun="employee" :count="false" />
        @endif
    </x-ui.card>

    <x-ui.modal :show="$recording" title="New balance entry" max-width="max-w-lg">
        <div class="grid gap-3 sm:grid-cols-2">
            <x-form.field label="Employee" name="form.employee_id" required class="sm:col-span-2"><x-form.select create="employees" name="form.employee_id" wire:model="form.employee_id"><option value="">Select…</option>@foreach ($choices as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Leave type" name="form.leave_type_id" required><x-form.select create="leave-types" name="form.leave_type_id" wire:model="form.leave_type_id"><option value="">Select…</option>@foreach ($types as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Leave year" name="form.leave_year" required><x-form.input name="form.leave_year" type="number" wire:model="form.leave_year" /></x-form.field>
            <x-form.field label="Entry" name="form.entry_type" required><x-form.select name="form.entry_type" wire:model="form.entry_type"><option value="opening">Opening balance</option><option value="allocation">Allocation</option><option value="adjustment">Adjustment</option></x-form.select></x-form.field>
            <x-form.field label="Days" name="form.days" required hint="Negative only for an adjustment."><x-form.input name="form.days" type="number" step="0.5" wire:model="form.days" /></x-form.field>
            <x-form.field label="Note" name="form.note" class="sm:col-span-2" hint="Required for an adjustment."><x-form.input name="form.note" wire:model="form.note" /></x-form.field>
        </div>
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="save">Record</x-ui.button></x-slot:footer>
    </x-ui.modal>

    <x-ui.modal :show="$history !== null" title="Balance history" max-width="max-w-2xl">
        <x-ui.table>
            <thead><tr><x-ui.th>Date</x-ui.th><x-ui.th>Leave type</x-ui.th><x-ui.th>Entry</x-ui.th><x-ui.th>Days</x-ui.th><x-ui.th>Note</x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($entries as $t)
                    <tr wire:key="tx-{{ $t->id }}"><td class="whitespace-nowrap px-3 py-2">{{ $t->effective_date->format('j M Y') }}</td><td class="px-3 py-2">{{ $t->type->name }}</td><td class="px-3 py-2">{{ $t::TYPES[$t->entry_type] }}</td><td class="px-3 py-2">{{ $t->days > 0 ? '+' : '' }}{{ $t->days }}</td><td class="px-3 py-2">{{ $t->note }}</td></tr>
                @empty
                    <tr><td colspan="5"><x-ui.empty-state title="No entries in this leave year" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-slot:footer><x-ui.button wire:click="closeModal">Close</x-ui.button></x-slot:footer>
    </x-ui.modal>
</div>
