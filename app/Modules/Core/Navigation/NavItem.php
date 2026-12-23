<?php

namespace App\Modules\Core\Navigation;

/**
 * One entry of the application navigation. Modules register their own items
 * with NavigationRegistry when (and only when) the page exists.
 */
final readonly class NavItem
{
    public function __construct(
        public string $key,
        public string $label,
        public string $icon,
        public ?string $route,
        public string $group = 'Workspace',
        public ?string $parent = null,
        public string $module = 'core',
        public int $order = 100,
        public bool $available = true,
        public ?string $permission = null,
        /** 'get' renders a link; 'post' renders a CSRF-protected form button (sign out). */
        public string $method = 'get',
        /** Route-name pattern that marks the item active; defaults to the route itself. */
        public ?string $active = null,
    ) {}

    public function activePattern(): string
    {
        return $this->active ?? (string) $this->route;
    }
}
