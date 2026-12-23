@props(['markOnly' => false, 'compact' => true])
<span {{ $attributes->class(['inline-flex items-center gap-1.5 font-semibold tracking-tight text-ink']) }}>
    <span class="grid size-7 place-items-center rounded bg-brand text-sm font-bold leading-none text-brand-contrast" aria-hidden="true">T</span>
    @unless ($markOnly)
        <span class="text-base">Tex</span>
    @endunless
</span>
