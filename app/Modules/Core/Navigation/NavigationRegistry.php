<?php

namespace App\Modules\Core\Navigation;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Central navigation registry. Only items that are available, routable and
 * permitted for the user are ever returned, so unimplemented modules leave no
 * dead links. Visibility here is convenience only; every route is protected
 * server-side as well.
 */
class NavigationRegistry
{
    /** Display order of groups. Modules may append to this list. */
    private array $groups = ['Workspace', 'Administration', 'Account'];

    /** @var array<string, NavItem> */
    private array $items = [];

    public function register(NavItem ...$items): void
    {
        foreach ($items as $item) {
            $this->items[$item->key] = $item;
        }
    }

    public function addGroup(string $group, ?string $before = null): void
    {
        if (in_array($group, $this->groups, true)) {
            return;
        }
        $at = $before ? array_search($before, $this->groups, true) : false;
        $at === false ? $this->groups[] = $group : array_splice($this->groups, $at, 0, [$group]);
    }

    /**
     * @return array<string, list<array{item: NavItem, children: list<NavItem>}>> group => entries
     */
    public function for(?User $user): array
    {
        $visible = collect($this->items)->filter(fn (NavItem $i) => $this->visible($i, $user));
        $children = $visible->filter(fn (NavItem $i) => $i->parent !== null)->groupBy('parent');

        $tree = [];
        foreach ($this->groups as $group) {
            $entries = $visible
                ->filter(fn (NavItem $i) => $i->group === $group && $i->parent === null)
                ->sortBy('order')
                ->map(fn (NavItem $i) => [
                    'item' => $i,
                    'children' => ($children[$i->key] ?? collect())->sortBy('order')->values()->all(),
                ])->values()->all();

            if ($entries !== []) {
                $tree[$group] = $entries;
            }
        }

        return $tree;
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
