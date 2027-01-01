<div class="space-y-4">
    <div class="grid gap-3 sm:grid-cols-3">
        <x-ui.card title="Current default shift"><p class="text-sm">{{ $current?->shiftType?->name ?? 'None assigned' }}@if ($current)<span class="block text-xs text-muted">since {{ $current->effective_from->format('j M Y') }}</span>@endif</p></x-ui.card>
        <x-ui.card title="Working calendar"><p class="text-sm">{{ $today->calendarName ?? 'None' }}<span class="block text-xs text-muted">{{ ['employee' => 'Assigned to this employee', 'assignment' => 'Set on the shift assignment', 'department' => 'From the department', 'division' => 'From the division', 'company' => 'Company default', 'none' => ''][$today->calendarSource] }}</span></p></x-ui.card>
        <x-ui.card title="Next scheduled shift"><p class="text-sm">@if ($next){{ $next->shiftName }}<span class="block text-xs text-muted">{{ $next->startsAt->format('D j M H:i') }} – {{ $next->endsAt->format('D H:i') }}</span>@else Nothing in the next two weeks @endif</p></x-ui.card>
    </div>

    <x-ui.card title="Next 14 days" :padding="false">
        <x-ui.table>
            <thead><tr><x-ui.th>Date</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th>Shift</x-ui.th><x-ui.th>Hours</x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @foreach ($days as $s)
                    <tr wire:key="d-{{ $s->date }}">
                        <td class="whitespace-nowrap px-3 py-1.5">{{ \Carbon\CarbonImmutable::parse($s->date)->format('D, j M') }}</td>
                        <td class="px-3 py-1.5">{{ $s->statusLabel() }}@if ($s->holidayName) <span class="text-muted">· {{ $s->holidayName }}</span>@endif @if ($s->isOverride())<x-ui.badge variant="brand">Override</x-ui.badge>@endif</td>
                        <td class="px-3 py-1.5">{{ $s->isScheduled() ? $s->shiftName : '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-1.5 tabular-nums">{{ $s->startsAt ? $s->startsAt->format('H:i').' – '.$s->endsAt->format('H:i').($s->overnight ? ' (+1)' : '') : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
    </x-ui.card>

    <x-ui.card title="Shift assignments (current, future and recent)" :padding="false">
        <x-slot:actions>@if ($canAssign)<x-ui.button size="sm" icon="plus" wire:click="openAssign">Assign shift</x-ui.button>@endif </x-slot:actions>
        <ul class="divide-y divide-line text-sm">
            @forelse ($history as $a)
                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><span>{{ $a->shiftType?->name }}<span class="text-muted"> · {{ $a->effective_from->format('j M Y') }} – {{ $a->effective_to?->format('j M Y') ?? 'ongoing' }}{{ $a->calendar ? ' · '.$a->calendar->name : '' }}</span></span><x-ui.badge>{{ ucfirst($a->phase()) }}</x-ui.badge></li>
            @empty
                <li class="px-4 py-3 text-muted">No assignments recorded.</li>
            @endforelse
        </ul>
    </x-ui.card>

    <x-ui.modal :show="$assigning" title="Assign default shift">
        <div class="space-y-3">
            <x-form.field label="Shift" name="form.shift_type_id" required><x-form.select create="shift-types" name="form.shift_type_id" wire:model="form.shift_type_id"><option value="">Select…</option>@foreach ($shifts as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Effective from" name="form.effective_from" required><x-form.input name="form.effective_from" type="date" wire:model="form.effective_from" /></x-form.field>
            <x-form.field label="Effective to (empty = ongoing)" name="form.effective_to"><x-form.input name="form.effective_to" type="date" wire:model="form.effective_to" /></x-form.field>
            <x-form.field label="Notes (optional)" name="form.notes"><x-form.input name="form.notes" wire:model="form.notes" /></x-form.field>
        </div>
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="save" loading="save">Assign</x-ui.button></x-slot:footer>
    </x-ui.modal>
</div>
