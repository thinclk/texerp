{{-- Dashboard summary card: only ever fed real, permission-checked figures. --}}
@props(['label', 'value', 'route' => null, 'hint' => null])
@php $tag = $route ? 'a' : 'div'; @endphp
<{{ $tag }} @if ($route) href="{{ route($route) }}" @endif class="rounded-card border border-line bg-surface px-4 py-3 {{ $route ? 'hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-brand' : '' }}">
    <p class="text-xs text-muted">{{ $label }}</p>
    <p class="break-words text-xl font-semibold tabular-nums">{{ is_int($value) ? number_format($value) : $value }}</p>
    @if ($hint)<p class="text-xs text-muted">{{ $hint }}</p>@endif
</{{ $tag }}>
