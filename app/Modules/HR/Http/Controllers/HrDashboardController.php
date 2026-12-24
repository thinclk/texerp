<?php

namespace App\Modules\HR\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\HR\Services\HrDashboard;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** HR landing page: real, scope-limited figures plus the grouped links. */
class HrDashboardController extends Controller
{
    public function __invoke(Request $request, NavigationRegistry $nav, HrDashboard $dashboard): View
    {
        $workspace = $nav->workspace('hr', $request->user());
        abort_if($workspace === null, 403);

        return view('modules.hr.dashboard', ['workspace' => $workspace, 'breakdown' => $dashboard->departmentBreakdown($request->user())] + $nav->landing($workspace, $request->user()));
    }
}
