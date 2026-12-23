<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Support\FinancialYear;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __invoke(Request $request, NavigationRegistry $nav): View
    {
        $user = $request->user();

        // Only real, permission-checked counts. Nothing is shown the user may not see.
        $stats = [];
        if ($user->can('core.users.view')) {
            $stats[] = ['label' => 'Active users', 'value' => User::query()->where('status', UserStatus::Active->value)->count(), 'route' => 'core.users.index'];
        }
        if ($user->can('core.roles.view')) {
            $stats[] = ['label' => 'Roles', 'value' => Role::query()->count(), 'route' => 'core.roles.index'];
        }

        $fy = FinancialYear::fromConfig();
        $start = $fy->yearFor(now());
        $fyLabel = $fy->label($start);
        $fyRange = $fy->startOf($start)->format('j M Y').' – '.$fy->endOf($start)->format('j M Y');

        return view('modules.core.home', [
            'company' => config('tex.company.name'),
            'financialYear' => $fyLabel,
            'financialYearRange' => $fyRange,
            'stats' => $stats,
            'workspaces' => array_values(array_filter($nav->workspaces($user), fn ($w) => $w->key !== 'home')),
        ]);
    }
}
