<?php

namespace App\Modules\HR\Models;

use App\Modules\Organisation\Models\OrgModel;

/** Base of the configurable HR masters (code, name, description, active flag). Never deleted; deactivated. */
abstract class HrMaster extends OrgModel
{
    protected $fillable = ['code', 'name', 'description', 'is_active'];

    public function auditPrefix(): string
    {
        return 'hr.';
    }

    public function auditValues(): array
    {
        return $this->only($this->fillable);
    }
}
