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

    {{-- Top-level workspaces only: no submodules, no expandable groups. --}}
    <nav class="flex-1 overflow-y-auto px-2 py-3 text-sm" aria-label="Workspaces">
        <ul class="space-y-0.5">
            @foreach ($workspaces as $workspace)
                @php $active = $workspace->key === $activeKey; @endphp
                <li>
                    <a href="{{ $workspace->url() }}" title="{{ $workspace->label }}" @if ($active) aria-current="page" @endif
                       class="flex items-center gap-2.5 rounded px-2 py-1.5 focus-visible:outline-2 focus-visible:outline-brand {{ $active ? 'bg-brand/10 font-medium text-brand' : 'text-muted hover:bg-surface-muted hover:text-ink' }}">
                        <x-ui.icon :name="$workspace->icon" class="size-[18px] shrink-0" />
                        <span :class="collapsed && 'lg:hidden'">{{ $workspace->label }}</span>
                    </a>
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
