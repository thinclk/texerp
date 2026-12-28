<?php

namespace App\Modules\HR\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Navigation\NavigationRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** HR overview: headline figures, charts and the way into each HR sub-workspace. */
class HrDashboardController extends Controller
{
    public function __invoke(Request $request, NavigationRegistry $nav): View
    {
        $workspace = $nav->workspace('hr', $request->user());
        abort_if($workspace === null, 403);

        return view('modules.core.workspaces.show', ['workspace' => $workspace] + $nav->landing($workspace, $request->user()));
    }
}
