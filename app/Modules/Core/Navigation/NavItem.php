<?php

namespace App\Modules\Core\Navigation;

/**
 * One link on a workspace landing page (or in the account menu). Modules
 * register their items with NavigationRegistry when, and only when, the page exists.
 */
final readonly class NavItem
{
    public function __construct(
        public string $key,
        public string $label,
        public string $icon,
        public ?string $route,
        /** Key of the Workspace the link appears in; null for account-menu items. */
        public ?string $workspace = null,
        /** Section heading inside the workspace (e.g. "Access Management"), or "Account". */
        public string $section = 'General',
        public string $module = 'core',
        public int $order = 100,
        public bool $available = true,
        public ?string $permission = null,
        public ?string $description = null,
        /** Also offered as a quick-action button at the top of the workspace (e.g. "New User"). */
        public bool $shortcut = false,
        /** 'get' renders a link; 'post' renders a CSRF-protected form button (sign out). */
        public string $method = 'get',
        /** Route-name pattern that marks the item (and its workspace) active; defaults to the route. */
        public ?string $active = null,
    ) {}

    public function activePattern(): string
    {
        return $this->active ?? (string) $this->route;
    }
}
