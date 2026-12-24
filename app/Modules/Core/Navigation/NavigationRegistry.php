<?php

namespace App\Modules\Core\Navigation;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Central navigation registry.
 *
 *  - Workspaces are the only things the sidebar lists.
 *  - NavItems are the links shown on a workspace landing page (grouped by section)
 *    and in the account menu.
 *
 * Only items that are available, routable and permitted for the user are returned, and
 * a workspace is hidden when none of its links is visible, so unimplemented modules
 * leave no dead links. Visibility here is convenience only: every route and Action is
 * protected server-side as well.
 */
class NavigationRegistry
{
    public const ACCOUNT = 'Account';

    /** @var array<string, Workspace> */
    private array $workspaces = [];

    /** @var array<string, NavItem> */
    private array $items = [];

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

    /** @return list<Workspace> visible workspaces in display order (the sidebar) */
    public function workspaces(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return collect($this->workspaces)
            ->filter(fn (Workspace $w) => $w->alwaysVisible || ($this->linksOf($w->key, $user)->isNotEmpty() && ($w->permission === null || $user->can($w->permission))))
            ->sortBy('order')->values()->all();
    }

    /** The workspace the user may open, or null when unknown or not permitted. */
    public function workspace(string $key, ?User $user): ?Workspace
    {
        return collect($this->workspaces($user))->first(fn (Workspace $w) => $w->key === $key);
    }

    public function exists(string $key): bool
    {
        return isset($this->workspaces[$key]);
    }

    /**
     * @return array{shortcuts: list<NavItem>, sections: array<string, list<NavItem>>, stats: list<array{label: string, value: int|string, route?: ?string}>}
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

        return [
            'shortcuts' => $links->filter(fn (NavItem $i) => $i->shortcut)->sortBy('order')->values()->all(),
            'sections' => array_filter($sections),
            'stats' => $workspace->stats ? array_values(($workspace->stats)($user)) : [],
        ];
    }

    /** @return list<NavItem> account-menu entries (profile, password, appearance, sign out) */
    public function accountMenu(?User $user): array
    {
        return $this->visibleItems($user)->filter(fn (NavItem $i) => $i->workspace === null && $i->section === self::ACCOUNT)
            ->sortBy('order')->values()->all();
    }

    /** Key of the workspace containing the current route, or null (e.g. account pages). */
    public function activeKey(?User $user): ?string
    {
        foreach ($this->workspaces($user) as $workspace) {
            if (request()->routeIs($workspace->landingRoute()) && in_array(request()->route('workspace'), [null, $workspace->key], true)) {
                return $workspace->key;
            }
            if ($this->linksOf($workspace->key, $user)->contains(fn (NavItem $i) => $i->route && request()->routeIs($i->activePattern()))) {
                return $workspace->key;
            }
        }

        return null;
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
