{{-- Server-driven dialog: render with :show="$property"; closing calls the Livewire method named by `close`. --}}
@props(['show' => false, 'title' => '', 'maxWidth' => 'max-w-md', 'close' => 'closeModal'])
@if ($show)
    <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto p-4 sm:items-center"
         x-data x-trap.noscroll="true" x-on:keydown.escape.window="$wire.{{ $close }}()"
         role="dialog" aria-modal="true" aria-label="{{ $title }}">
        <div class="fixed inset-0 bg-ink/40" wire:click="{{ $close }}" aria-hidden="true"></div>
        <div class="relative my-auto w-full {{ $maxWidth }} rounded-card border border-line bg-surface shadow-xl">
            <header class="flex items-center justify-between border-b border-line px-4 py-2.5">
                <h2 class="text-sm font-semibold">{{ $title }}</h2>
                <x-ui.icon-button icon="x" label="Close" wire:click="{{ $close }}" />
            </header>
            <div class="px-4 py-4 text-sm">{{ $slot }}</div>
            @isset($footer)
                <footer class="flex justify-end gap-2 border-t border-line px-4 py-3">{{ $footer }}</footer>
            @endisset
        </div>
    </div>
@endif
