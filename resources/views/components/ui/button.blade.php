@props(['variant' => 'secondary', 'size' => 'md', 'href' => null, 'type' => 'button', 'icon' => null, 'loading' => null])
@php
    $classes = 'inline-flex items-center justify-center gap-1.5 rounded border font-medium whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-not-allowed disabled:opacity-50 '
        .match ($size) { 'sm' => 'px-2 py-1 text-xs', default => 'px-3 py-1.5 text-sm' }.' '
        .match ($variant) {
            'primary' => 'border-brand bg-brand text-brand-contrast hover:opacity-90',
            'danger' => 'border-danger bg-danger text-white hover:opacity-90',
            'ghost' => 'border-transparent bg-transparent text-muted hover:bg-surface-muted hover:text-ink',
            default => 'border-line bg-surface text-ink hover:bg-surface-muted',
        };
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class([$classes]) }}>
        @if ($icon)<x-ui.icon :name="$icon" class="size-4" />@endif{{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class([$classes]) }} @if ($loading) wire:loading.attr="disabled" wire:target="{{ $loading }}" @endif>
        @if ($icon)<x-ui.icon :name="$icon" class="size-4" />@endif{{ $slot }}
    </button>
@endif
