<?php

namespace App\Modules\Organisation\Policies;

use App\Models\User;
use App\Modules\Organisation\Models\OrgModel;
use App\Modules\Organisation\Services\AccessScope;

/**
 * Policy of an Organisation master. Permission AND the user's division/department
 * access scope must both allow a record; Super Administrators pass through Gate::before.
 */
abstract class MasterPolicy
{
    public function __construct(protected readonly AccessScope $scope) {}

    /** e.g. "org.departments" */
    abstract protected function prefix(): string;

    public function viewAny(User $actor): bool
    {
        return $actor->can($this->prefix().'.view');
    }

    public function view(User $actor, OrgModel $record): bool
    {
        return $actor->can($this->prefix().'.view') && $this->scope->allowsRecord($actor, $record);
    }

    public function create(User $actor): bool
    {
        return $actor->can($this->prefix().'.create');
    }

    public function update(User $actor, OrgModel $record): bool
    {
        return $actor->can($this->prefix().'.update') && $this->scope->allowsRecord($actor, $record);
    }

    public function deactivate(User $actor, OrgModel $record): bool
    {
        return $actor->can($this->prefix().'.deactivate') && $this->scope->allowsRecord($actor, $record);
    }
}
