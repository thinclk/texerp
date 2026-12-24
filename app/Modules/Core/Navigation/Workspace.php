<?php

namespace App\Modules\Core\Navigation;

use App\Models\User;
use Closure;

/**
 * A top-level workspace: one sidebar entry and one landing page that groups links
 * from any number of backend modules. Backend modules stay independent of this
 * grouping; they only register NavItems that name the workspace they appear in.
 */
final readonly class Workspace
{
    /**
     * @param  list<string>  $sections  display order of the section headings inside the landing page
     * @param  (Closure(User): list<array{label: string, value: int|string, route?: ?string}>)|null  $stats
     *                                                                                                       Dashboard data provider. Called ONLY for a user who can see the workspace, and it must itself
     *                                                                                                       return only figures that user may see (check permissions per figure).
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $icon,
        public ?string $description = null,
        public int $order = 100,
        /** Visible to every signed-in user even with no links (Home). */
        public bool $alwaysVisible = false,
        /** Named route of a bespoke landing page; null uses the generic workspace page. */
        public ?string $route = null,
        public array $sections = [],
        public ?Closure $stats = null,
        /** Needed (in addition to having at least one visible link) to open the workspace. */
        public ?string $permission = null,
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
