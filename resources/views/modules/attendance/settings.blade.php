<div>
    <x-ui.page-header title="Attendance Settings" :breadcrumbs="$breadcrumbs">
        <x-slot:badge><span wire:dirty class="rounded-full bg-warning/15 px-2 py-0.5 text-xs font-medium text-warning">Not Saved</span></x-slot:badge>
        <x-slot:actions>@if ($canUpdate)<x-ui.button variant="primary" icon="check" wire:click="save" loading="save">Save</x-ui.button>@endif </x-slot:actions>
    </x-ui.page-header>
    <x-ui.card title="Processing and approval" class="max-w-2xl">
        <div class="space-y-4 text-sm">
            <x-form.field label="Source data complete through (optional)" name="form.data_complete_through" hint="Confirm only when every check-in up to this date has been loaded. Scheduled days without punches can then be recorded as Absent; until then they stay Pending.">
                <x-form.input name="form.data_complete_through" type="date" wire:model="form.data_complete_through" :disabled="! $canUpdate" />
            </x-form.field>
            <x-form.field label="Duplicate punch window (seconds)" name="form.duplicate_window_seconds" required hint="A repeat of the same punch type within this time is ignored in calculations. The raw check-in is kept.">
                <x-form.input name="form.duplicate_window_seconds" type="number" wire:model="form.duplicate_window_seconds" :disabled="! $canUpdate" />
            </x-form.field>
            <x-form.checkbox wire:model="form.allow_self_approval" label="Allow people to approve their own corrections" :disabled="! $canUpdate" />
            <p class="text-xs text-muted">Punch interpretation, working-hour method, grace periods and thresholds are set per shift under Working Time Rules.</p>
        </div>
    </x-ui.card>
</div>
