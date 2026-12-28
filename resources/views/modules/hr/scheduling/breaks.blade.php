<div class="space-y-4">
    <x-ui.card title="Duration summary">
        <dl class="grid gap-3 text-sm sm:grid-cols-3">
            @foreach (['gross' => 'Gross scheduled shift', 'breaks' => 'Total breaks', 'paid' => 'Paid breaks', 'unpaid' => 'Unpaid breaks', 'productive' => 'Net productive', 'excluding_unpaid' => 'Excluding unpaid breaks'] as $key => $label)
                <div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="font-medium tabular-nums">{{ App\Modules\HR\Support\ShiftMath::hours($summary[$key]) }}</dd></div>
            @endforeach
        </dl>
        <p class="mt-3 text-xs text-muted">{{ $overnight ? 'Overnight shift: it belongs to the date it starts on. ' : '' }}These are scheduled durations, not statutory hours or payable overtime.</p>
    </x-ui.card>

    <x-ui.card title="Breaks">
        <x-slot:actions>@if ($canUpdate)<x-ui.button size="sm" icon="plus" wire:click="add">Add break</x-ui.button>@endif </x-slot:actions>
        <x-form.error name="breaks" />
        @forelse ($breaks as $i => $b)
            <div wire:key="br-{{ $i }}" class="mb-3 grid items-end gap-3 border-b border-line pb-3 text-sm last:mb-0 last:border-0 last:pb-0 sm:grid-cols-4 lg:grid-cols-7">
                @foreach (['sequence' => ['Order', 'number'], 'name' => ['Name', 'text'], 'duration_minutes' => ['Minutes', 'number'], 'start_time' => ['Start (optional)', 'time'], 'end_time' => ['End (optional)', 'time']] as $field => [$label, $type])
                    <x-form.field :label="$label" :name="'breaks.'.$i.'.'.$field">
                        <x-form.input :name="'breaks.'.$i.'.'.$field" :type="$type" wire:model="breaks.{{ $i }}.{{ $field }}" :disabled="! $canUpdate" />
                    </x-form.field>
                @endforeach
                <div class="space-y-1">
                    <x-form.checkbox wire:model="breaks.{{ $i }}.is_paid" label="Paid" :disabled="! $canUpdate" /><br>
                    <x-form.checkbox wire:model="breaks.{{ $i }}.is_active" label="Active" :disabled="! $canUpdate" />
                </div>
                @if ($canUpdate)<div><x-ui.button size="sm" variant="ghost" icon="trash" wire:click="remove({{ $i }})">Remove</x-ui.button></div>@endif
            </div>
        @empty
            <p class="text-sm text-muted">No breaks defined.</p>
        @endforelse
        @if ($canUpdate)<div class="mt-3"><x-ui.button variant="primary" icon="check" wire:click="save" loading="save">Save breaks</x-ui.button></div>@endif
    </x-ui.card>
</div>
