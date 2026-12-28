{{-- The conditions currently applied, each removable. --}}
@props(['data'])
@if ($data['chips'])
    <ul class="flex flex-wrap items-center gap-2 border-b border-line px-3 py-2 text-sm" aria-label="Applied filters">
        @foreach ($data['chips'] as $chip)
            <li wire:key="chip-{{ $chip['index'] }}" class="inline-flex items-center gap-1 rounded-full border border-line bg-surface-muted py-0.5 pl-2.5 pr-1">
                <span><span class="text-muted">{{ $chip['label'] }}</span> {{ $chip['op'] }} <strong class="font-medium">{{ $chip['value'] }}</strong></span>
                <button type="button" wire:click="removeFilter({{ $chip['index'] }})" class="rounded-full p-0.5 text-muted hover:bg-line hover:text-ink focus-visible:outline-2 focus-visible:outline-brand" aria-label="Remove filter {{ $chip['label'] }}"><x-ui.icon name="x" class="size-3.5" /></button>
            </li>
        @endforeach
        <li><button type="button" wire:click="clearFilters" class="text-brand hover:underline underline-offset-2">Clear all</button></li>
    </ul>
@endif
