<header class="sticky top-0 z-20 flex h-12 items-center gap-2 border-b border-line bg-surface px-3 sm:px-4">
    <button type="button" class="rounded p-1.5 text-muted hover:bg-surface-muted lg:hidden" x-on:click="mobileOpen = true" aria-label="Open menu">
        <x-ui.icon name="menu" class="size-5" />
    </button>

    <p class="truncate text-sm font-medium">{{ app(App\Modules\Organisation\Services\CompanySettings::class)->name() }}</p>

    <div class="ml-auto flex items-center gap-1">
        @stack('header-tools') {{-- future: global search, favourites --}}
        {{-- Quick theme toggle (light <-> dark); full choice lives in Account > Appearance. --}}
        <button type="button" class="rounded p-1.5 text-muted hover:bg-surface-muted hover:text-ink" x-data x-on:click="$store.theme.toggle()" aria-label="Toggle light/dark theme">
            <x-ui.icon name="moon" class="size-5" x-show="! $store.theme.isDark" />
            <x-ui.icon name="sun" class="size-5" x-show="$store.theme.isDark" x-cloak />
        </button>

        <x-ui.dropdown align="right" width="w-60">
            <x-slot:trigger>
                <button type="button" class="flex items-center gap-2 rounded p-1 hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-brand" aria-label="Account menu">
                    <x-ui.avatar :user="auth()->user()" class="size-7" />
                    <span class="hidden max-w-32 truncate text-sm sm:block">{{ auth()->user()->name }}</span>
                    <x-ui.icon name="chevron-down" class="hidden size-4 text-muted sm:block" />
                </button>
            </x-slot:trigger>

            <div class="border-b border-line px-3 py-2">
                <p class="truncate text-sm font-medium">{{ auth()->user()->name }}</p>
                <p class="truncate text-xs text-muted">{{ '@'.auth()->user()->username }}</p>
            </div>
            @foreach (app(App\Modules\Core\Navigation\NavigationRegistry::class)->accountMenu(auth()->user()) as $item)
                @if ($item->method === 'post')
                    <form method="POST" action="{{ route($item->route) }}" class="border-t border-line">
                        @csrf
                        <x-ui.dropdown-item type="submit" :icon="$item->icon">{{ $item->label }}</x-ui.dropdown-item>
                    </form>
                @else
                    <x-ui.dropdown-item :href="route($item->route)" :icon="$item->icon">{{ $item->label }}</x-ui.dropdown-item>
                @endif
            @endforeach
        </x-ui.dropdown>
    </div>
</header>
