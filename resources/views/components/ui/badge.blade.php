@props(['variant' => 'neutral'])
@php
    $tone = match ($variant) {
        'success' => 'bg-success/15 text-success',
        'warning' => 'bg-warning/20 text-warning',
        'danger' => 'bg-danger/15 text-danger',
        'brand' => 'bg-brand/15 text-brand',
        default => 'bg-surface-muted text-muted',
    };
@endphp
<span {{ $attributes->class(['inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium', $tone]) }}>{{ $slot }}</span>
