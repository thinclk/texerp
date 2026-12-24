<div>
    <x-ui.page-header title="HR Settings" :breadcrumbs="['Home' => route('core.home'), 'Human Resources' => route('core.workspaces.show', 'hr'), 'HR Settings' => null]">
        <x-slot:actions>@if ($canEdit)<x-ui.button variant="primary" icon="check" wire:click="save" loading="save">Save</x-ui.button>@endif</x-slot:actions>
    </x-ui.page-header>
    <x-ui.card title="Employment confirmation" class="max-w-2xl">
        <div class="grid gap-4 text-sm">
            @foreach ($definitions as $name => $d)
                @include('modules.hr._f', ['label' => $d['label'], 'path' => "values.$name", 'hint' => $d['hint'], 'disabled' => ! $canEdit])
            @endforeach
        </div>
        <p class="mt-4 text-xs text-muted">Employee code and EPF number formats are configured under Numbering Series. The confirmation period applies to employees created from now on; existing expected dates are not recalculated.</p>
    </x-ui.card>
</div>
