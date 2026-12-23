@props(['title' => null, 'padding' => true])
<section {{ $attributes->class(['rounded-card border border-line bg-surface']) }}>
    @if ($title || isset($actions))
        <header class="flex items-center justify-between gap-2 border-b border-line px-4 py-2.5">
            <h2 class="text-sm font-semibold">{{ $title }}</h2>
            @isset($actions)<div class="flex items-center gap-2">{{ $actions }}</div>@endisset
        </header>
    @endif
    <div @class(['p-4' => $padding])>{{ $slot }}</div>
</section>
