<?php

namespace App\Modules\Payroll\Livewire;

use App\Modules\Core\Navigation\Breadcrumbs;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use Livewire\Component;
use Livewire\WithPagination;

/** Shared by payroll pages: the page permission is re-checked on every request. */
abstract class PayrollPage extends Component
{
    use HandlesActions, WithPagination;

    protected const PERMISSION = '';

    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->can(static::PERMISSION), 403);
    }

    /** @return array<int, string> */
    protected function employeeChoices(): array
    {
        return Employee::query()->visibleTo(auth()->user())->orderBy('display_name')->limit(2000)->get()->mapWithKeys(fn ($e) => [$e->id => $e->label()])->all();
    }

    /** @param  array<string, ?string>  $tail */
    protected function crumbs(array $tail): array
    {
        return Breadcrumbs::for('hr-payroll', $tail);
    }
}
