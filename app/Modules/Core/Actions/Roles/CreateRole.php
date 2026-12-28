<?php

namespace App\Modules\Core\Actions\Roles;

use App\Models\User;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\RoleRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class CreateRole
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** New roles start with NO permissions. */
    public function execute(User $actor, string $name, ?string $description = null): Role
    {
        Gate::forUser($actor)->authorize('create', Role::class);

        ['name' => $name, 'description' => $description] = Validator::make(
            ['name' => trim($name), 'description' => $description === null ? null : trim($description)],
            RoleRules::rules(),
        )->validate() + ['description' => null];

        return DB::transaction(function () use ($actor, $name, $description) {
            $role = Role::create([
                'name' => trim($name),
                'guard_name' => 'web',
                'description' => $description ? trim($description) : null,
            ]);
            $this->audit->record('role.created', $role, null, ['name' => $role->name, 'description' => $role->description], $actor);

            return $role;
        });
    }
}
