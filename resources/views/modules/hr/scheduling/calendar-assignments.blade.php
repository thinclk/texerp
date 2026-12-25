<x-ui.card title="Who follows this calendar">
    <p class="mb-3 text-sm text-muted">{{ $calendar->is_default ? 'This is the company default: everyone follows it unless another calendar is assigned to them on that calendar’s page.' : 'Assign only where a different pattern is really needed. An employee assignment beats a department, which beats a division.' }}</p>
    @if ($canAssign)
        <div class="mb-4 grid items-end gap-3 text-sm sm:grid-cols-5">
            <x-form.field label="Level" name="form.scope_type"><x-form.select name="form.scope_type" wire:model.live="form.scope_type"><option value="division">Division</option><option value="department">Department</option><option value="employee">Employee</option></x-form.select></x-form.field>
            <x-form.field label="Who" name="form.target_id"><x-form.select name="form.target_id" wire:model="form.target_id"><option value="">Select…</option>@foreach ($targets as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="From" name="form.effective_from"><x-form.input name="form.effective_from" type="date" wire:model="form.effective_from" /></x-form.field>
            <x-form.field label="To (optional)" name="form.effective_to"><x-form.input name="form.effective_to" type="date" wire:model="form.effective_to" /></x-form.field>
            <div><x-ui.button variant="primary" icon="plus" wire:click="save" loading="save">Assign</x-ui.button></div>
        </div>
    @endif
    <x-ui.table>
        <thead><tr><x-ui.th>Applies to</x-ui.th><x-ui.th>From</x-ui.th><x-ui.th>To</x-ui.th><x-ui.th><span class="sr-only">Actions</span></x-ui.th></tr></thead>
        <tbody class="divide-y divide-line">
            @forelse ($rows as $a)
                <tr wire:key="ca-{{ $a->id }}">
                    <td class="px-3 py-2">{{ $a->targetLabel() }}</td>
                    <td class="px-3 py-2">{{ $a->effective_from->format('j M Y') }}</td>
                    <td class="px-3 py-2">{{ $a->effective_to?->format('j M Y') ?? 'open' }}</td>
                    <td class="px-3 py-2 text-right">@if ($canAssign && ($a->effective_to === null || $a->effective_to->isAfter(today())))<x-ui.button size="sm" wire:click="end({{ $a->id }})" wire:confirm="End this calendar assignment?">End</x-ui.button>@endif</td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-3 py-4 text-center text-muted">No specific assignments.</td></tr>
            @endforelse
        </tbody>
    </x-ui.table>
</x-ui.card>
