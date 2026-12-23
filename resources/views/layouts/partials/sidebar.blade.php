@inject('navigation', 'App\Modules\Core\Navigation\NavigationRegistry')
@php $tree = $navigation->for(auth()->user()); @endphp
<aside
    class="fixed inset-y-0 left-0 z-40 flex w-56 flex-col border-r border-line bg-surface transition-[width,transform] duration-150 lg:translate-x-0"
    :class="[mobileOpen ? 'translate-x-0' : '-translate-x-full', collapsed ? 'lg:w-14' : 'lg:w-56']"
    aria-label="Primary"
>
    <div class="flex h-12 shrink-0 items-center justify-between border-b border-line px-3">
        <a href="{{ route('core.home') }}" class="flex items-center gap-2" aria-label="Tex home">
            <x-ui.wordmark :compact="false" x-show="! collapsed || mobileOpen" />
            <x-ui.wordmark :mark-only="true" x-show="collapsed && ! mobileOpen" x-cloak class="hidden lg:flex" />
        </a>
        <button type="button" class="rounded p-1 text-muted hover:bg-surface-muted lg:hidden" x-on:click="mobileOpen = false" aria-label="Close menu">
            <x-ui.icon name="x" class="size-5" />
        </button>
    </div>

    <nav class="flex-1 overflow-y-auto px-2 py-3 text-sm" aria-label="Main navigation">
        @foreach ($tree as $group => $entries)
            <div class="mb-3">
                <p class="mb-1 px-2 text-xs font-semibold uppercase tracking-wide text-muted" :class="collapsed && 'lg:hidden'">{{ $group }}</p>
                <div class="mb-1 hidden border-t border-line" :class="collapsed && 'lg:block'"></div>
                <ul class="space-y-0.5">
                    @foreach ($entries as $entry)
                        @php $item = $entry['item']; $active = $item->route && request()->routeIs($item->activePattern()); @endphp
                        <li>
                            @if ($item->method === 'post')
                                <form method="POST" action="{{ route($item->route) }}">
                                    @csrf
                                    <button type="submit" class="flex w-full items-center gap-2.5 rounded px-2 py-1.5 text-left text-muted hover:bg-surface-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-brand" title="{{ $item->label }}">
                                        <x-ui.icon :name="$item->icon" class="size-[18px] shrink-0" />
                                        <span :class="collapsed && 'lg:hidden'">{{ $item->label }}</span>
                                    </button>
                                </form>
                            @else
                                <a href="{{ route($item->route) }}" title="{{ $item->label }}" @if ($active) aria-current="page" @endif
                                   class="flex items-center gap-2.5 rounded px-2 py-1.5 focus-visible:outline-2 focus-visible:outline-brand {{ $active ? 'bg-surface-muted font-medium text-brand' : 'text-muted hover:bg-surface-muted hover:text-ink' }}">
                                    <x-ui.icon :name="$item->icon" class="size-[18px] shrink-0" />
                                    <span :class="collapsed && 'lg:hidden'">{{ $item->label }}</span>
                                </a>
                            @endif

                            @if ($entry['children'])
                                <ul class="ml-7 mt-0.5 space-y-0.5 border-l border-line pl-2" :class="collapsed && 'lg:hidden'">
                                    @foreach ($entry['children'] as $child)
                                        <li>
                                            <a href="{{ route($child->route) }}" class="block rounded px-2 py-1 {{ request()->routeIs($child->activePattern()) ? 'font-medium text-brand' : 'text-muted hover:text-ink' }}">{{ $child->label }}</a>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    <div class="hidden border-t border-line p-2 lg:block">
        <button type="button" x-on:click="toggleCollapse()" class="flex w-full items-center gap-2.5 rounded px-2 py-1.5 text-sm text-muted hover:bg-surface-muted hover:text-ink"
                :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'" :aria-expanded="(! collapsed).toString()">
            <x-ui.icon name="chevrons-left" class="size-[18px] shrink-0 transition-transform" ::class="collapsed && 'rotate-180'" />
            <span :class="collapsed && 'lg:hidden'">Collapse</span>
        </button>
    </div>
</aside>
