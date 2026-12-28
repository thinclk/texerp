{{-- "Filter" button + popover (field / condition / value). Needs a component using Core HasFilterBuilder; pass $this->filterBuilderData(). --}}
@props(['data'])
<div x-data="{ open: false }" x-on:keydown.escape.window="open = false" x-on:click.outside="open = false" class="relative">
    <button type="button" x-on:click="open = ! open" :aria-expanded="open.toString()" aria-haspopup="dialog"
            class="inline-flex items-center gap-1.5 rounded border border-line bg-surface px-3 py-1.5 text-sm font-medium hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
        <x-ui.icon name="columns" class="size-4 text-muted" /> Filter
        @if (count($data['chips']))<span class="rounded-full bg-brand px-1.5 text-xs text-brand-contrast">{{ count($data['chips']) }}</span>@endif
    </button>
    <div x-show="open" x-cloak x-transition.opacity.duration.100ms role="dialog" aria-label="Add a filter"
         class="absolute left-0 z-30 mt-1 w-72 space-y-3 rounded border border-line bg-surface p-3 text-sm shadow-lg">
        <div>
            <label for="draftField" class="mb-1 block text-xs font-medium text-muted">Field</label>
            <x-form.select name="draftField" wire:model.live="draftField">
                <option value="">Choose a field…</option>
                @foreach ($data['fields'] as $name => $label)<option value="{{ $name }}">{{ $label }}</option>@endforeach
            </x-form.select>
        </div>
        @if ($data['draftType'])
            <div>
                <label for="draftOp" class="mb-1 block text-xs font-medium text-muted">Condition</label>
                <x-form.select name="draftOp" wire:model="draftOp">
                    @foreach ($data['ops'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </x-form.select>
            </div>
            <div>
                <label for="draftValue" class="mb-1 block text-xs font-medium text-muted">Value</label>
                @if ($data['draftType'] === 'select')
                    <x-form.select name="draftValue" wire:model="draftValue">
                        <option value="">Choose…</option>
                        @foreach ($data['options'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </x-form.select>
                @else
                    <x-form.input name="draftValue" :type="$data['draftType'] === 'date' ? 'date' : 'text'" wire:model="draftValue" wire:keydown.enter="addFilter" autocomplete="off" />
                @endif
                <x-form.error name="draftValue" />
            </div>
            <div class="flex justify-end"><x-ui.button variant="primary" size="sm" icon="plus" wire:click="addFilter">Add filter</x-ui.button></div>
        @else
            <p class="text-xs text-muted">Pick a field, then how to compare it. Several filters combine (all must match).</p>
        @endif
    </div>
</div>
