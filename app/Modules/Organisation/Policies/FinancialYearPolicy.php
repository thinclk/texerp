<?php

namespace App\Modules\Organisation\Policies;

use App\Models\User;
use App\Modules\Organisation\Models\FinancialYear;

class FinancialYearPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('org.financial-years.view');
    }

    public function view(User $actor, FinancialYear $year): bool
    {
        return $actor->can('org.financial-years.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('org.financial-years.create');
    }

    public function update(User $actor, FinancialYear $year): bool
    {
        return $actor->can('org.financial-years.update') && ! $year->is_closed;
    }

    public function close(User $actor, FinancialYear $year): bool
    {
        return $actor->can('org.financial-years.close');
    }
}
