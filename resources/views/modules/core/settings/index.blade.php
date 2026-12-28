<div>
    <x-ui.page-header title="System Settings" :breadcrumbs="['Home' => route('core.home'), 'Administration' => route('core.workspaces.show', 'administration'), 'System Settings' => null]">
        <x-slot:actions>
            @if ($canUpdate)<x-ui.button variant="primary" icon="check" wire:click="save" loading="save">Save</x-ui.button>@endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-4 lg:grid-cols-2">
        <x-ui.card title="Sign-in protection">
            <p class="mb-4 text-xs text-muted">Stored in the <code>settings</code> table. Until you save a value the built-in default applies.</p>
            <form wire:submit="save" class="space-y-4">
                @foreach ($editable as $name => $s)
                    <x-form.field :label="$s['label']" :name="'values.'.$name" :hint="$s['hint'].' (default '.$s['default'].', allowed '.$s['min'].'–'.$s['max'].($s['customised'] ? ', customised' : '').')'">
                        <x-form.input :name="'values.'.$name" type="number" wire:model="values.{{ $name }}" :disabled="! $canUpdate" />
                    </x-form.field>
                @endforeach
                <button type="submit" class="sr-only" tabindex="-1">Save</button>
            </form>
            @unless ($canUpdate)<p class="mt-3 text-xs text-muted">You can view these settings but not change them.</p>@endunless
        </x-ui.card>

        <x-ui.card title="Where other values come from">
            <dl class="divide-y divide-line text-sm">
                @foreach ($rows as [$label, $value, $source])
                    <div class="py-2">
                        <div class="flex justify-between gap-4"><dt class="text-muted">{{ $label }}</dt><dd class="text-right">{{ $value }}</dd></div>
                        <p class="text-xs text-muted">{{ $source }}</p>
                    </div>
                @endforeach
            </dl>
        </x-ui.card>
    </div>
</div>
