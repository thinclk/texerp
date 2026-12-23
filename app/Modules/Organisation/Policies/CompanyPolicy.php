<?php

namespace App\Modules\Organisation\Policies;

use App\Models\User;
use App\Modules\Organisation\Models\Company;

class CompanyPolicy
{
    public function view(User $actor, Company $company): bool
    {
        return $actor->can('org.company.view');
    }

    public function update(User $actor, Company $company): bool
    {
        return $actor->can('org.company.update');
    }
}
