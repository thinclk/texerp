{{-- "Showing 1–15 of 40 users": sits in the list toolbar, right-aligned, level with the filters. --}}
@props(['paginator', 'noun' => 'records'])
<p {{ $attributes->class(['ml-auto text-sm text-muted']) }} aria-live="polite">
    @if ($paginator->total() === 0)
        0 {{ $noun }}
    @else
        {{ $paginator->lastItem() }} of {{ $paginator->total() }} {{ $noun }}
    @endif
</p>
