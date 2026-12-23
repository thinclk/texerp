{{-- Header cell. With `field`, renders a sort button calling the component's sortBy(). --}}
@props(['field' => null, 'sort' => null, 'dir' => 'asc'])
<th scope="col" @if ($field) aria-sort="{{ $sort === $field ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none' }}" @endif
    {{ $attributes->class(['whitespace-nowrap border-b border-line bg-surface-muted px-3 py-2 text-xs font-semibold uppercase tracking-wide text-muted']) }}>
    @if ($field)
        <button type="button" wire:click="sortBy('{{ $field }}')" class="inline-flex items-center gap-1 uppercase hover:text-ink focus-visible:outline-2 focus-visible:outline-brand">
            {{ $slot }}
            @if ($sort === $field)<x-ui.icon :name="$dir === 'asc' ? 'chevron-up' : 'chevron-down'" class="size-3.5" />@endif
        </button>
    @else
        {{ $slot }}
    @endif
</th>
