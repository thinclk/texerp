@props(['icon', 'label'])
<button type="button" {{ $attributes->class(['inline-flex size-8 items-center justify-center rounded text-muted transition-colors hover:bg-surface-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-50']) }} aria-label="{{ $label }}" title="{{ $label }}">
    <x-ui.icon :name="$icon" class="size-[18px]" />
</button>
