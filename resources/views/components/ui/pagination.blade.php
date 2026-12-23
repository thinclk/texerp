{{-- Livewire pagination (component must use WithPagination). Shows the record count too. --}}
@props(['paginator', 'noun' => 'records', 'count' => true, 'perPage' => false])
@php
    $current = $paginator->currentPage();
    $last = $paginator->lastPage();
    $from = max(1, $current - 2);
    $to = min($last, $current + 2);
@endphp
@if ($count || $perPage || $paginator->hasPages())
<div class="flex flex-wrap items-center justify-between gap-2 border-t border-line px-3 py-2 text-sm text-muted">
    <div class="flex items-center gap-3">
    @if ($count)
    <p>
        @if ($paginator->total() === 0)
            0 {{ $noun }}
        @else
            {{ $paginator->lastItem() }} of {{ $paginator->total() }} {{ $noun }}
        @endif
    </p>
    @endif
    @if ($perPage)
        <label class="flex items-center gap-1.5">Rows per page
            <select wire:model.live="perPage" class="rounded border border-line bg-surface px-1.5 py-1 text-sm text-ink">
                @foreach ([10, 15, 25, 50, 100] as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach
            </select>
        </label>
    @endif
    </div>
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
@endif
