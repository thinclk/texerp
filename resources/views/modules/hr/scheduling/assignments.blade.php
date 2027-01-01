<div>
    <x-ui.page-header title="Shift Assignments" subtitle="The default shift of each employee. Use the Shift Roster for one-off changes."
        :breadcrumbs="\App\Modules\Core\Navigation\Breadcrumbs::for('hr-time', ['Shift Assignments' => null])">
        <x-slot:actions>@if ($canCreate)<x-ui.button variant="primary" icon="plus" wire:click="openNew">New assignment</x-ui.button>@endif </x-slot:actions>
    </x-ui.page-header>
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search employees" /></div>
            <x-ui.filter-button :data="$builder" />
            @if ($search !== '' || $builder['chips'])<x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>@endif
            <x-ui.record-count :paginator="$page" noun="assignments" />
        </div>
        <x-ui.filter-chips :data="$builder" />
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr><x-ui.th>Employee</x-ui.th><x-ui.th>Shift</x-ui.th><x-ui.th>Calendar</x-ui.th><x-ui.th>From</x-ui.th><x-ui.th>To</x-ui.th><x-ui.th>Phase</x-ui.th><x-ui.th>Notes</x-ui.th><x-ui.th><span class="sr-only">Actions</span></x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $a)
                    @php $phase = $a->phase(); @endphp
                    <tr wire:key="sa-{{ $a->id }}" class="hover:bg-surface-muted/60">
                        <td class="px-3 py-2"><a href="{{ route('hr.employees.show', $a->employee_id) }}" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $a->employee?->display_name }}</a><span class="block font-mono text-xs text-muted">{{ $a->employee?->employee_code }}</span></td>
                        <td class="px-3 py-2">{{ $a->shiftType?->name }}</td>
                        <td class="px-3 py-2 text-muted">{{ $a->calendar?->name ?? 'Inherited' }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ $a->effective_from->format('j M Y') }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ $a->effective_to?->format('j M Y') ?? 'open' }}</td>
                        <td class="px-3 py-2"><x-ui.badge :variant="match ($phase) { 'current' => 'success', 'upcoming' => 'warning', default => 'neutral' }">{{ ucfirst($phase) }}</x-ui.badge></td>
                        <td class="px-3 py-2 text-xs">{{ $a->notes ?? '—' }}</td>
                        <td class="px-3 py-2 text-right">@if ($canEnd && in_array($phase, ['upcoming', 'current']))<x-ui.button size="sm" wire:click="end({{ $a->id }})" wire:confirm="{{ $phase === 'upcoming' ? 'Cancel this planned assignment?' : 'End this assignment after today?' }}">{{ $phase === 'upcoming' ? 'Cancel' : 'End' }}</x-ui.button>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-ui.empty-state icon="clipboard" title="No shift assignments" description="Assign a default shift to your employees." /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="assignment" :count="false" :per-page="true" />
    </x-ui.card>

    <x-ui.modal :show="$creating" title="New shift assignment" max-width="max-w-2xl">
        <div class="grid gap-3 sm:grid-cols-2">
            <x-form.field label="Shift" name="form.shift_type_id" required><x-form.select create="shift-types" name="form.shift_type_id" wire:model="form.shift_type_id"><option value="">Select…</option>@foreach ($shifts as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Working calendar (optional)" name="form.working_calendar_id"><x-form.select create="working-calendars" name="form.working_calendar_id" wire:model="form.working_calendar_id"><option value="">Inherit</option>@foreach ($calendars as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Effective from" name="form.effective_from" required><x-form.input name="form.effective_from" type="date" wire:model="form.effective_from" /></x-form.field>
            <x-form.field label="Effective to (empty = ongoing)" name="form.effective_to"><x-form.input name="form.effective_to" type="date" wire:model="form.effective_to" /></x-form.field>
            <x-form.field label="Notes (optional)" name="form.notes" class="sm:col-span-2"><x-form.input name="form.notes" wire:model="form.notes" /></x-form.field>
        </div>
        <fieldset class="mt-4">
            <legend class="mb-2 font-semibold">Employees ({{ count($picked) }} selected){{ $canBulk ? '' : ' — you may assign one at a time' }}</legend>
            <x-form.error name="form.employee_ids" />
            <div class="mb-2 flex flex-wrap items-center gap-2">
                <div class="w-full sm:w-48"><x-ui.search wire:model.live.debounce.300ms="pickSearch" placeholder="Search" /></div>
                <select wire:model.live="pickDepartment" aria-label="Department" class="rounded border border-line bg-surface px-2 py-1.5 text-sm"><option value="">All departments</option>@foreach ($departments as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                <x-form.checkbox wire:model.live="pickUnassigned" label="Without a shift" />
                @if ($canBulk)<x-ui.button size="sm" wire:click="pickAll">Select all shown</x-ui.button>@endif
                @if ($picked)<x-ui.button size="sm" variant="ghost" wire:click="$set('picked', [])">Clear</x-ui.button>@endif
            </div>
            <div class="max-h-52 overflow-y-auto rounded border border-line">
                @forelse ($candidates as $e)
                    <label wire:key="pick-{{ $e->id }}" class="flex cursor-pointer items-center gap-2 border-b border-line px-3 py-1.5 last:border-0 hover:bg-surface-muted">
                        <input type="checkbox" value="{{ $e->id }}" wire:model.live="picked" class="size-4 accent-[var(--tx-brand)]">
                        <span>{{ $e->display_name }}</span><span class="ml-auto font-mono text-xs text-muted">{{ $e->employee_code }}</span>
                    </label>
                @empty
                    <p class="px-3 py-3 text-muted">No employees match.</p>
                @endforelse
            </div>
        </fieldset>
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="save" loading="save">Assign</x-ui.button></x-slot:footer>
    </x-ui.modal>
</div>
