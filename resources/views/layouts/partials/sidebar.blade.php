@inject('navigation', 'App\Modules\Core\Navigation\NavigationRegistry')
@php
    $workspaces = $navigation->workspaces(auth()->user());
    $activeKey = $navigation->activeKey(auth()->user());
@endphp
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

    {{-- Workspaces and their sub-workspaces only; lists and records are reached from a workspace dashboard. --}}
    <nav class="flex-1 overflow-y-auto px-2 py-3 text-sm" aria-label="Workspaces">
        <ul class="space-y-0.5">
            @foreach ($workspaces as $workspace)
                @php
                    $children = $navigation->children($workspace->key, auth()->user());
                    $current = $workspace->key === $activeKey;
                    $within = $current || in_array($activeKey, array_map(fn ($c) => $c->key, $children), true);
                @endphp
                <li @if ($children) x-data="{ open: @js($within) || localStorage.getItem('tex-nav-{{ $workspace->key }}') === 'open' }" @endif>
                    <div class="flex items-center gap-0.5">
                        <a href="{{ $navigation->urlFor($workspace, auth()->user()) }}" title="{{ $workspace->label }}" @if ($current) aria-current="page" @endif
                           class="flex min-w-0 flex-1 items-center gap-2.5 rounded px-2 py-1.5 focus-visible:outline-2 focus-visible:outline-brand {{ $current ? 'bg-brand/10 font-medium text-brand' : ($within ? 'font-medium text-ink hover:bg-surface-muted' : 'text-muted hover:bg-surface-muted hover:text-ink') }}">
                            <x-ui.icon :name="$workspace->icon" class="size-[18px] shrink-0" />
                            <span class="truncate" :class="collapsed && 'lg:hidden'">{{ $workspace->label }}</span>
                        </a>
                        @if ($children)
                            <button type="button" class="shrink-0 rounded p-1 text-muted hover:bg-surface-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-brand" :class="collapsed && 'lg:hidden'"
                                    x-on:click="open = ! open; localStorage.setItem('tex-nav-{{ $workspace->key }}', open ? 'open' : 'closed')"
                                    aria-controls="nav-{{ $workspace->key }}" :aria-expanded="open.toString()" aria-label="Toggle {{ $workspace->label }} sections">
                                <x-ui.icon name="chevron-right" class="size-4 transition-transform" ::class="open && 'rotate-90'" />
                            </button>
                        @endif
                    </div>
                    @if ($children)
                        <ul id="nav-{{ $workspace->key }}" x-show="open" @unless ($within) x-cloak @endunless class="mt-0.5 space-y-0.5">
                            @foreach ($children as $child)
                                @php $active = $child->key === $activeKey; @endphp
                                <li>
                                    <a href="{{ $child->url() }}" title="{{ $child->label }}" @if ($active) aria-current="page" @endif
                                       class="flex items-center gap-2 rounded py-1.5 pr-2 pl-7 focus-visible:outline-2 focus-visible:outline-brand {{ $active ? 'bg-brand/10 font-medium text-brand' : 'text-muted hover:bg-surface-muted hover:text-ink' }}"
                                       :class="collapsed && 'lg:pl-2'">
                                        <x-ui.icon :name="$child->icon" class="size-4 shrink-0" />
                                        <span class="truncate" :class="collapsed && 'lg:hidden'">{{ $child->label }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
    </nav>

    <div class="hidden border-t border-line p-2 lg:block">
        <button type="button" x-on:click="toggleCollapse()" class="flex w-full items-center gap-2.5 rounded px-2 py-1.5 text-sm text-muted hover:bg-surface-muted hover:text-ink"
                :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'" :aria-expanded="(! collapsed).toString()">
            <x-ui.icon name="chevrons-left" class="size-[18px] shrink-0 transition-transform" ::class="collapsed && 'rotate-180'" />
            <span :class="collapsed && 'lg:hidden'">Collapse</span>
        </button>
    </div>
</aside>
