<div>
    <x-ui.page-header title="Salary Structures & Assignments" subtitle="Basic pay comes from each employee's compensation record; a structure adds components." :breadcrumbs="$breadcrumbs">
        <x-slot:actions>@if ($active === 'structures' && $canEdit)<x-ui.button variant="primary" icon="plus" wire:click="edit">New structure</x-ui.button>@endif </x-slot:actions>
    </x-ui.page-header>
    <x-ui.tabs :tabs="$tabs" :active="$active" />

    @if ($active === 'structures')
        <x-ui.card :padding="false">
            <x-ui.table>
                <thead><tr><x-ui.th>Name</x-ui.th><x-ui.th>Code</x-ui.th><x-ui.th>In force</x-ui.th><x-ui.th>Lines</x-ui.th><x-ui.th>Status</x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($structures as $s)
                        <tr wire:key="s-{{ $s->id }}">
                            <td class="px-3 py-2">@if ($canEdit)<button type="button" wire:click="edit({{ $s->id }})" class="font-medium hover:text-brand hover:underline">{{ $s->name }}</button>@else{{ $s->name }}@endif</td>
                            <td class="px-3 py-2 font-mono text-xs">{{ $s->code }}</td>
                            <td class="px-3 py-2">{{ $s->effective_from->format('j M Y') }} – {{ $s->effective_to?->format('j M Y') ?? 'open' }}</td>
                            <td class="px-3 py-2">{{ $s->lines_count }}</td>
                            <td class="px-3 py-2">{{ $s->is_active ? 'Active' : 'Inactive' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty-state title="No salary structures" /></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
        </x-ui.card>
    @else
        <x-ui.card :padding="false">
            <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
                <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search employees" /></div>
                <x-ui.record-count :paginator="$page" noun="assignments" />
            </div>
            <x-ui.table>
                <thead><tr><x-ui.th>Employee</x-ui.th><x-ui.th>Calculation</x-ui.th><x-ui.th>Basic / rate</x-ui.th><x-ui.th>From</x-ui.th><x-ui.th>Structure</x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($page as $a)
                        <tr wire:key="a-{{ $a->id }}">
                            <td class="px-3 py-2">{{ $names[$a->employee_id]?->display_name }} <span class="block font-mono text-xs text-muted">{{ $names[$a->employee_id]?->employee_code }}</span></td>
                            <td class="px-3 py-2">{{ $a->calculationType->name }}</td>
                            <td class="px-3 py-2 tabular-nums">{{ number_format((float) $a->getRawOriginal('base_rate'), 2) }}</td>
                            <td class="px-3 py-2">{{ $a->effective_from->format('j M Y') }}</td>
                            <td class="px-3 py-2">
                                <select class="rounded-md border border-line bg-surface px-2 py-1 text-sm" aria-label="Salary structure" @disabled(! $canEdit) wire:change="assign({{ $a->id }}, $event.target.value)">
                                    <option value="">None</option>
                                    @foreach ($structures->filter(fn ($s) => $s->is_active || $s->id === $a->salary_structure_id) as $s)<option value="{{ $s->id }}" @selected($a->salary_structure_id === $s->id)>{{ $s->name }}</option>@endforeach
                                </select>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty-state title="No compensation records" description="Add compensation on the employee's record first." /></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
            <x-ui.pagination :paginator="$page" noun="assignments" :count="false" />
        </x-ui.card>
    @endif

    <x-ui.modal :show="$editing" title="Salary structure" max-width="max-w-3xl">
        @if ($editing)
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.field label="Code" name="form.code" required><x-form.input name="form.code" wire:model="form.code" /></x-form.field>
                <x-form.field label="Name" name="form.name" required><x-form.input name="form.name" wire:model="form.name" /></x-form.field>
                <x-form.field label="In force from" name="form.effective_from" required><x-form.input name="form.effective_from" type="date" wire:model="form.effective_from" /></x-form.field>
                <x-form.field label="Until (optional)" name="form.effective_to"><x-form.input name="form.effective_to" type="date" wire:model="form.effective_to" /></x-form.field>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="form.is_active"> Active</label>
            </div>
            <p class="mt-4 text-sm font-medium">Components, in calculation order</p>
            <p class="text-xs text-muted">Formulas use + − × (*) ÷ (/), brackets, min() and max(), with BASE, BASIC, WORKED_DAYS, ABSENT_DAYS, UNPAID_DAYS, PAID_LEAVE_DAYS, PAYABLE_HOURS, OT_HOURS, PERIOD_DAYS, EMPLOYED_DAYS and the codes of earlier lines.</p>
            @foreach ($form['lines'] as $i => $line)
                <div wire:key="line-{{ $i }}" class="mt-2 grid gap-2 rounded-md border border-line p-2 sm:grid-cols-6">
                    <x-form.field label="Component" name="form.lines.{{ $i }}.salary_component_id" class="sm:col-span-2"><x-form.select create="salary-components" name="form.lines.{{ $i }}.salary_component_id" wire:model="form.lines.{{ $i }}.salary_component_id"><option value="">Select…</option>@foreach ($components as $c)<option value="{{ $c->id }}">{{ $c->name }} ({{ $c->code }})</option>@endforeach</x-form.select></x-form.field>
                    <x-form.field label="Method" name="form.lines.{{ $i }}.method"><x-form.select name="form.lines.{{ $i }}.method" wire:model.live="form.lines.{{ $i }}.method">@foreach (App\Modules\Payroll\Models\StructureLine::METHODS as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</x-form.select></x-form.field>
                    @if (($line['method'] ?? '') === 'formula')
                        <x-form.field label="Formula" name="form.lines.{{ $i }}.formula" class="sm:col-span-3"><x-form.input name="form.lines.{{ $i }}.formula" wire:model="form.lines.{{ $i }}.formula" /></x-form.field>
                    @else
                        <x-form.field :label="($line['method'] ?? '') === 'percent' ? 'Percent' : 'Amount'" name="form.lines.{{ $i }}.value"><x-form.input name="form.lines.{{ $i }}.value" wire:model="form.lines.{{ $i }}.value" /></x-form.field>
                        @if (($line['method'] ?? '') === 'percent')<x-form.field label="Of codes" name="form.lines.{{ $i }}.base_codes" class="sm:col-span-2"><x-form.input name="form.lines.{{ $i }}.base_codes" wire:model="form.lines.{{ $i }}.base_codes" /></x-form.field>@endif
                    @endif
                    <x-form.field label="Only if absent days ≤" name="form.lines.{{ $i }}.max_absent_days" class="sm:col-span-2"><x-form.input name="form.lines.{{ $i }}.max_absent_days" wire:model="form.lines.{{ $i }}.max_absent_days" /></x-form.field>
                    <x-form.field label="Order" name="form.lines.{{ $i }}.sequence"><x-form.input name="form.lines.{{ $i }}.sequence" type="number" wire:model="form.lines.{{ $i }}.sequence" /></x-form.field>
                    <div class="flex items-end"><x-ui.button size="sm" variant="ghost" wire:click="removeLine({{ $i }})">Remove</x-ui.button></div>
                </div>
            @endforeach
            <x-ui.button size="sm" icon="plus" class="mt-2" wire:click="addLine">Add component</x-ui.button>
        @endif
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="save">Save</x-ui.button></x-slot:footer>
    </x-ui.modal>
</div>
