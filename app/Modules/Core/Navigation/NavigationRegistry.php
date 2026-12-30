<?php

namespace App\Modules\Core\Navigation;

use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Central navigation registry.
 *
 *  - Workspaces and their sub-workspaces are the only things the sidebar lists (one level of nesting).
 *  - NavItems are the links shown on a workspace dashboard (grouped by section) and in the account menu.
 *  - Modules may contribute KPI and chart providers to any workspace.
 *
 * Only items that are available, routable and permitted for the user are returned, and a workspace is
 * hidden when it has no visible link or sub-workspace, so unimplemented modules leave no dead links.
 * Visibility here is convenience only: every route and Action is protected server-side as well.
 */
class NavigationRegistry
{
    public const ACCOUNT = 'Account';

    /** @var array<string, Workspace> */
    private array $workspaces = [];

    /** @var array<string, NavItem> */
    private array $items = [];

    /** @var array<string, list<array{stats: ?Closure, charts: ?Closure}>> */
    private array $providers = [];

    public function registerWorkspace(Workspace ...$workspaces): void
    {
        foreach ($workspaces as $workspace) {
            $this->workspaces[$workspace->key] = $workspace;
        }
    }

    public function register(NavItem ...$items): void
    {
        foreach ($items as $item) {
            $this->items[$item->key] = $item;
        }
    }

    /** A module's figures for a workspace (its own or another module's). Same rules as Workspace::$stats. */
    public function provide(string $workspace, ?Closure $stats = null, ?Closure $charts = null): void
    {
        $this->providers[$workspace][] = ['stats' => $stats, 'charts' => $charts];
    }

    /** @return list<Workspace> visible top-level workspaces in display order (the sidebar) */
    public function workspaces(?User $user): array
    {
        return collect($this->workspaces)
            ->filter(fn (Workspace $w) => $w->parent === null && $w->available && ($this->canOpen($w, $user) || $this->children($w->key, $user) !== []))
            ->sortBy('order')->values()->all();
    }

    /** @return list<Workspace> the sub-workspaces the user may open, in display order */
    public function children(string $key, ?User $user): array
    {
        if (! $this->exists($key)) {
            return [];
        }

        return collect($this->workspaces)
            ->filter(fn (Workspace $w) => $w->parent === $key && $this->canOpen($w, $user))
            ->sortBy('order')->values()->all();
    }

    /** The workspace whose dashboard the user may open, or null when unknown or not permitted. */
    public function workspace(string $key, ?User $user): ?Workspace
    {
        $workspace = $this->workspaces[$key] ?? null;

        return $workspace && $this->canOpen($workspace, $user) ? $workspace : null;
    }

    public function exists(string $key): bool
    {
        return (bool) ($this->workspaces[$key] ?? null)?->available;
    }

    /** Where the sidebar entry leads: the own dashboard, else the first sub-workspace the user may open. */
    public function urlFor(Workspace $workspace, User $user): string
    {
        return $this->canOpen($workspace, $user) ? $workspace->url() : $this->children($workspace->key, $user)[0]->url();
    }

    /** @return array<string, ?string> Home, the parent and the workspace; a crumb the user cannot open is not a link. */
    public function trail(string $key, ?User $user): array
    {
        $chain = [];
        for ($w = $this->workspaces[$key] ?? null; $w !== null; $w = $w->parent ? ($this->workspaces[$w->parent] ?? null) : null) {
            array_unshift($chain, $w);
        }
        $trail = ['Home' => route('core.home')];
        foreach ($chain as $w) {
            $trail[$w->label] = $this->canOpen($w, $user) ? $w->url() : null;
        }

        return $trail;
    }

    /**
     * @return array{shortcuts: list<NavItem>, sections: array<string, list<NavItem>>, stats: list<array{label: string, value: int|string, route?: ?string}>, charts: list<array<string, mixed>>, children: list<Workspace>}
     */
    public function landing(Workspace $workspace, User $user): array
    {
        $links = $this->linksOf($workspace->key, $user);

        $sections = [];
        foreach ($workspace->sections as $name) {
            $sections[$name] = [];
        }
        foreach ($links->reject(fn (NavItem $i) => $i->shortcut)->sortBy('order') as $item) {
            $sections[$item->section][] = $item;
        }

        $providers = [['stats' => $workspace->stats, 'charts' => $workspace->charts], ...($this->providers[$workspace->key] ?? [])];
        $collect = fn (string $type) => collect($providers)->flatMap(fn (array $p) => $p[$type] ? ($p[$type])($user) : [])->values()->all();

        return [
            'shortcuts' => $links->filter(fn (NavItem $i) => $i->shortcut)->sortBy('order')->values()->all(),
            'sections' => array_filter($sections),
            'stats' => $collect('stats'),
            'charts' => $this->mergeLists($collect('charts')),
            'children' => $this->children($workspace->key, $user),
        ];
    }

    /** Several modules may contribute rows to one list (same title); they are shown as one block. */
    private function mergeLists(array $charts): array
    {
        $out = [];
        foreach ($charts as $i => $chart) {
            $key = $chart['type'] === 'list' ? 'list:'.$chart['title'] : $i;
            if (isset($out[$key])) {
                array_push($out[$key]['items'], ...$chart['items']);
            } else {
                $out[$key] = $chart;
            }
        }

        return array_values($out);
    }

    /** @return list<NavItem> account-menu entries (profile, password, appearance, sign out) */
    public function accountMenu(?User $user): array
    {
        return $this->visibleItems($user)->filter(fn (NavItem $i) => $i->workspace === null && $i->section === self::ACCOUNT)
            ->sortBy('order')->values()->all();
    }

    /** Key of the (sub-)workspace containing the current route, or null (e.g. account pages). */
    public function activeKey(?User $user): ?string
    {
        // Sub-workspaces first: the most specific match wins.
        $all = collect($this->workspaces($user))->flatMap(fn (Workspace $w) => [...$this->children($w->key, $user), $w]);

        foreach ($all as $workspace) {
            if (request()->routeIs($workspace->landingRoute()) && in_array(request()->route('workspace'), [null, $workspace->key], true)) {
                return $workspace->key;
            }
            if ($this->linksOf($workspace->key, $user)->contains(fn (NavItem $i) => $i->route && request()->routeIs($i->activePattern()))) {
                return $workspace->key;
            }
        }

        return null;
    }

    private function canOpen(Workspace $workspace, ?User $user): bool
    {
        if (! $user || ! $workspace->available) {
            return false;
        }
        if ($workspace->alwaysVisible) {
            return true;
        }

        return ($this->linksOf($workspace->key, $user)->isNotEmpty() || $this->children($workspace->key, $user) !== [])
            && ($workspace->permission === null || $user->can($workspace->permission));
    }

    /** @return Collection<int, NavItem> */
    private function linksOf(string $workspaceKey, ?User $user)
    {
        return $this->visibleItems($user)->filter(fn (NavItem $i) => $i->workspace === $workspaceKey)->values();
    }

    /** @return Collection<string, NavItem> */
    private function visibleItems(?User $user)
    {
        return collect($this->items)->filter(fn (NavItem $i) => $this->visible($i, $user));
    }

    private function visible(NavItem $item, ?User $user): bool
    {
        if (! $item->available || ! $user) {
            return false;
        }
        if ($item->route !== null && ! Route::has($item->route)) {
            return false;
        }

        return $item->permission === null || $user->can($item->permission);
    }
}
