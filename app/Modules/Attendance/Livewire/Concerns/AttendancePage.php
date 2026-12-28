<?php

namespace App\Modules\Attendance\Livewire\Concerns;

use App\Modules\Core\Navigation\Breadcrumbs;
use App\Modules\HR\Livewire\Concerns\HandlesActions;

/** Shared by attendance pages: run Actions, and re-check the page permission on every request (not only on mount). */
trait AttendancePage
{
    use HandlesActions;

    protected function allow(string $permission): void
    {
        abort_unless((bool) auth()->user()?->can($permission), 403);
    }

    /** @return array<string, string> */
    protected function breadcrumbs(string $title, string $workspace = 'hr-time'): array
    {
        return Breadcrumbs::for($workspace, [$title => null]);
    }

    protected function cleanPerPage(int $value, int $default = 15): int
    {
        return in_array($value, [10, 15, 25, 50, 100], true) ? $value : $default;
    }

    protected function isDate(string $value): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false;
    }
}
