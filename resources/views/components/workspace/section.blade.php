{{-- A titled group of workspace links. Always expanded: essential links are never hidden. --}}
@props(['title', 'items'])
<section aria-labelledby="ws-{{ Str::slug($title) }}" class="mb-6">
    <h2 id="ws-{{ Str::slug($title) }}" class="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">{{ $title }}</h2>
    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($items as $item)<x-workspace.link :item="$item" />@endforeach
    </div>
</section>
