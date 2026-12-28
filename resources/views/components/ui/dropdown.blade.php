@props(['align' => 'right', 'width' => 'w-48'])
<div x-data="{ open: false }" x-on:keydown.escape.window="open = false" x-on:click.outside="open = false" class="relative">
    <div x-on:click="open = ! open" :aria-expanded="open.toString()" aria-haspopup="menu">{{ $trigger }}</div>
    <div x-show="open" x-cloak x-transition.opacity.duration.100ms role="menu"
         x-on:click="open = false"
         x-on:keydown.arrow-down.prevent="$focus.wrap().next()" x-on:keydown.arrow-up.prevent="$focus.wrap().previous()"
         class="absolute z-30 mt-1 rounded border border-line bg-surface py-1 shadow-lg {{ $width }} {{ $align === 'right' ? 'right-0' : 'left-0' }}">
        {{ $slot }}
    </div>
</div>
