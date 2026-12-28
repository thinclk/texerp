<?php

namespace App\Modules\Core\Workspaces;

use App\Models\User;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Role;

/**
 * Real figures for the Administration workspace. Each figure is returned only if the
 * user may open the page that owns the underlying data, so nothing leaks through a dashboard.
 */
final class AdministrationStats
{
    /** @return list<array{label: string, value: int, route: string}> */
    public function __invoke(User $user): array
    {
        $stats = [];

        if ($user->can('core.users.view')) {
            $stats[] = ['label' => 'Active users', 'value' => User::query()->where('status', UserStatus::Active->value)->count(), 'route' => 'core.users.index'];
            $inactive = User::query()->where('status', '!=', UserStatus::Active->value)->count();
            if ($inactive > 0) {
                $stats[] = ['label' => 'Inactive or suspended users', 'value' => $inactive, 'route' => 'core.users.index'];
            }
        }
        if ($user->can('core.roles.view')) {
            $stats[] = ['label' => 'Roles', 'value' => Role::query()->count(), 'route' => 'core.roles.index'];
        }
        if ($user->can('core.audit.view')) {
            $stats[] = ['label' => 'Activity in the last 24 hours', 'value' => AuditLog::query()->where('created_at', '>=', now()->subDay())->count(), 'route' => 'core.audit.index'];
        }

        return $stats;
    }
}
