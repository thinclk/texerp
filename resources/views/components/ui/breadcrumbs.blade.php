@props(['items' => []])
@if ($items)
    <nav aria-label="Breadcrumb" class="mb-3">
        <ol class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted">
            @foreach ($items as $label => $url)
                @php $last = $loop->last; @endphp
                <li class="flex items-center gap-2">
                    @if ($url && ! $last)
                        <a href="{{ $url }}" class="rounded px-1 py-0.5 -mx-1 hover:bg-surface-muted hover:text-ink hover:underline underline-offset-2">{{ $label }}</a>
                        <x-ui.icon name="chevron-right" class="size-3.5 text-muted/70" />
                    @else
                        <span @if ($last) aria-current="page" class="font-medium text-ink" @endif>{{ $label }}</span>
                        @unless ($last)<x-ui.icon name="chevron-right" class="size-3.5 text-muted/70" />@endunless
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
