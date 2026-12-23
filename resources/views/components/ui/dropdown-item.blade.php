@props(['href' => null, 'icon' => null, 'type' => 'button', 'danger' => false])
@php $cls = 'flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm hover:bg-surface-muted focus-visible:bg-surface-muted focus-visible:outline-none '.($danger ? 'text-danger' : 'text-ink'); @endphp
@if ($href)
    <a href="{{ $href }}" role="menuitem" {{ $attributes->class([$cls]) }}>@if ($icon)<x-ui.icon :name="$icon" class="size-4 text-muted" />@endif{{ $slot }}</a>
@else
    <button type="{{ $type }}" role="menuitem" {{ $attributes->class([$cls]) }}>@if ($icon)<x-ui.icon :name="$icon" class="size-4 text-muted" />@endif{{ $slot }}</button>
@endif
