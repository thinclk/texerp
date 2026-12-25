<?php

namespace App\Modules\Core\Navigation;

/** Breadcrumbs of a page inside a workspace: Home > Parent > Workspace > the given tail. */
final class Breadcrumbs
{
    /**
     * @param  array<string, ?string>  $tail  label => url (null for the current page)
     * @return array<string, ?string>
     */
    public static function for(string $workspace, array $tail = []): array
    {
        return app(NavigationRegistry::class)->trail($workspace, auth()->user()) + $tail;
    }
}
