@props(['placeholder' => 'Search…'])
<div class="relative">
    <x-ui.icon name="search" class="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted" />
    <input type="search" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}"
           {{ $attributes->class(['w-full rounded border border-line bg-surface py-1.5 pl-8 pr-3 text-sm placeholder:text-muted focus:border-brand focus:outline-none focus:ring-1 focus:ring-brand']) }}>
</div>
