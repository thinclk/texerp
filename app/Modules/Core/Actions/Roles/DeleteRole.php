<?php

namespace App\Modules\Core\Actions\Roles;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

class DeleteRole
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, Role $role): void
    {
        if ($role->isProtected()) {
            throw new DomainException('The protected role "'.$role->name.'" cannot be deleted.');
        }
        Gate::forUser($actor)->authorize('delete', $role);

        DB::transaction(function () use ($actor, $role) {
            $users = DB::table(config('permission.table_names.model_has_roles'))->where('role_id', $role->getKey())->count();
            if ($users > 0) {
                throw new DomainException("This role is assigned to {$users} user(s). Remove it from them first.");
            }

            $snapshot = ['name' => $role->name, 'permissions' => $role->permissions()->pluck('name')->all()];
            $role->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $this->audit->record('role.deleted', $role, $snapshot, null, $actor, $snapshot['name']);
        });
    }
}
