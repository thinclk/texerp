@props(['type' => 'info'])
@php
    [$tone, $icon, $role] = match ($type) {
        'success' => ['border-success/40 bg-success/10', 'check-circle', 'status'],
        'warning' => ['border-warning/50 bg-warning/10', 'alert', 'alert'],
        'danger', 'error' => ['border-danger/40 bg-danger/10', 'x-circle', 'alert'],
        default => ['border-brand/30 bg-brand/10', 'info', 'status'],
    };
@endphp
<div role="{{ $role }}" {{ $attributes->class(['flex items-start gap-2 rounded border px-3 py-2 text-sm', $tone]) }}>
    <x-ui.icon :name="$icon" class="mt-0.5 size-4" />
    <div class="min-w-0 flex-1">{{ $slot }}</div>
</div>
