@props(['items' => []])
@if ($items)
    <nav aria-label="Breadcrumb" class="mb-1">
        <ol class="flex flex-wrap items-center gap-1 text-xs text-muted">
            @foreach ($items as $label => $url)
                @php $last = $loop->last; @endphp
                <li class="flex items-center gap-1">
                    @if ($url && ! $last)
                        <a href="{{ $url }}" class="hover:text-ink hover:underline">{{ $label }}</a>
                        <x-ui.icon name="chevron-right" class="size-3" />
                    @else
                        <span @if ($last) aria-current="page" class="text-ink" @endif>{{ $label }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
