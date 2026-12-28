@props(['title' => null])
<x-layouts::base :title="$title">
    <div
        x-data="{
            collapsed: localStorage.getItem('tex-sidebar') === 'collapsed',
            mobileOpen: false,
            toggleCollapse() { this.collapsed = ! this.collapsed; localStorage.setItem('tex-sidebar', this.collapsed ? 'collapsed' : 'expanded'); },
        }"
        x-on:keydown.escape.window="mobileOpen = false"
        class="min-h-screen"
    >
        <a href="#main" class="sr-only z-50 rounded bg-brand px-3 py-2 text-brand-contrast focus:not-sr-only focus:fixed focus:left-2 focus:top-2">Skip to content</a>
        <x-ui.loading-bar />

        {{-- Mobile overlay --}}
        <div x-show="mobileOpen" x-cloak x-transition.opacity class="fixed inset-0 z-30 bg-ink/40 lg:hidden" x-on:click="mobileOpen = false" aria-hidden="true"></div>

        @include('layouts.partials.sidebar')

        <div class="transition-[padding] duration-150" :class="collapsed ? 'lg:pl-14' : 'lg:pl-56'">
            @include('layouts.partials.header')

            <main id="main" class="px-4 py-4 sm:px-6" tabindex="-1">
                <x-ui.flash />
                {{ $slot }}
            </main>
        </div>
    </div>
</x-layouts::base>
