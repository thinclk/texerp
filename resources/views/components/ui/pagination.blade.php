{{-- Livewire pagination (component must use WithPagination). Shows the record count too. --}}
@props(['paginator', 'noun' => 'records'])
@php
    $current = $paginator->currentPage();
    $last = $paginator->lastPage();
    $from = max(1, $current - 2);
    $to = min($last, $current + 2);
@endphp
<div class="flex flex-wrap items-center justify-between gap-2 border-t border-line px-3 py-2 text-sm text-muted">
    <p>
        @if ($paginator->total() === 0)
            0 {{ $noun }}
        @else
            Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }} {{ $noun }}
        @endif
    </p>
    @if ($paginator->hasPages())
        <nav aria-label="Pagination" class="flex items-center gap-1">
            <button type="button" wire:click="previousPage" @disabled($paginator->onFirstPage()) class="rounded border border-line px-2 py-1 hover:bg-surface-muted disabled:opacity-40" aria-label="Previous page">
                <x-ui.icon name="chevron-left" class="size-4" />
            </button>
            @if ($from > 1)
                <button type="button" wire:click="gotoPage(1)" class="rounded px-2 py-1 hover:bg-surface-muted">1</button>
                @if ($from > 2)<span class="px-1">…</span>@endif
            @endif
            @for ($p = $from; $p <= $to; $p++)
                <button type="button" wire:click="gotoPage({{ $p }})" @if ($p === $current) aria-current="page" @endif
                        class="rounded px-2 py-1 {{ $p === $current ? 'bg-brand text-brand-contrast' : 'hover:bg-surface-muted' }}">{{ $p }}</button>
            @endfor
            @if ($to < $last)
                @if ($to < $last - 1)<span class="px-1">…</span>@endif
                <button type="button" wire:click="gotoPage({{ $last }})" class="rounded px-2 py-1 hover:bg-surface-muted">{{ $last }}</button>
            @endif
            <button type="button" wire:click="nextPage" @disabled(! $paginator->hasMorePages()) class="rounded border border-line px-2 py-1 hover:bg-surface-muted disabled:opacity-40" aria-label="Next page">
                <x-ui.icon name="chevron-right" class="size-4" />
            </button>
        </nav>
    @endif
</div>
