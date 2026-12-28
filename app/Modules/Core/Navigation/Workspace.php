<?php

namespace App\Modules\Core\Navigation;

use App\Models\User;
use Closure;

/**
 * A workspace: a sidebar entry with its own dashboard that groups links from any number of backend modules.
 * A workspace with a `parent` is a sub-workspace, listed under that parent. One level of nesting only.
 * Backend modules stay independent of this grouping; they register NavItems that name the workspace they
 * appear in, and may contribute figures to it with NavigationRegistry::provide().
 */
final readonly class Workspace
{
    /**
     * @param  list<string>  $sections  display order of the section headings inside the dashboard
     * @param  (Closure(User): list<array{label: string, value: int|string, route?: ?string}>)|null  $stats
     *                                                                                                       KPI provider. Called ONLY for a user who can see the workspace, and it must itself
     *                                                                                                       return only figures that user may see (check permissions and access scope per figure).
     * @param  (Closure(User): list<array<string, mixed>>)|null  $charts  chart provider with the same rules; shapes are in x-workspace.chart
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $icon,
        public ?string $description = null,
        public int $order = 100,
        /** Visible to every signed-in user even with no links (Home). */
        public bool $alwaysVisible = false,
        /** Named route of a bespoke dashboard route; null uses the generic workspace page. */
        public ?string $route = null,
        public array $sections = [],
        public ?Closure $stats = null,
        /** Needed (in addition to having something visible inside) to open the workspace's own dashboard. */
        public ?string $permission = null,
        /** Key of the parent workspace; null for a top-level workspace. */
        public ?string $parent = null,
        public ?Closure $charts = null,
        /** False reserves the definition for a module that is not built: never listed, and its URL is a 404. */
        public bool $available = true,
    ) {}

    public function landingRoute(): string
    {
        return $this->route ?? 'core.workspaces.show';
    }

    public function url(): string
    {
        return $this->route ? route($this->route) : route('core.workspaces.show', $this->key);
    }
}
