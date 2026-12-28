<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Navigation\NavigationRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Generic workspace landing page. Unknown workspace: 404. Known but not permitted: 403. */
class WorkspaceController extends Controller
{
    public function show(Request $request, NavigationRegistry $nav, string $workspace): View|RedirectResponse
    {
        abort_unless($nav->exists($workspace), 404);
        $definition = $nav->workspace($workspace, $request->user());
        abort_if($definition === null, 403);

        if ($definition->route !== null) {
            return redirect()->route($definition->route);
        }

        return view('modules.core.workspaces.show', ['workspace' => $definition] + $nav->landing($definition, $request->user()));
    }
}
