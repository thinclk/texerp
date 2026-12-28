<?php

namespace App\Modules\Organisation\Models;

/** Deliberately not tied to a department: the same designation can exist anywhere. */
class Designation extends OrgModel
{
    protected $table = 'designations';

    protected $fillable = ['code', 'name', 'description', 'is_active'];

    public function auditValues(): array
    {
        return $this->only($this->fillable);
    }
}
