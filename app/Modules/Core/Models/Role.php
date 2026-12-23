<?php

namespace App\Modules\Core\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Spatie role extended with a description and a protection flag.
 * Protected roles (Super Administrator) cannot be renamed, deleted or demoted.
 */
class Role extends SpatieRole
{
    protected function casts(): array
    {
        return ['is_protected' => 'boolean'];
    }

    public function isProtected(): bool
    {
        return (bool) $this->is_protected;
    }

    public function isSuperAdmin(): bool
    {
        return $this->name === config('tex.super_admin_role');
    }
}
