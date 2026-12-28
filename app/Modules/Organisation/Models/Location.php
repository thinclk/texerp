<?php

namespace App\Modules\Organisation\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Location extends OrgModel
{
    protected $table = 'locations';

    protected $fillable = ['company_id', 'code', 'name', 'type', 'address', 'phone', 'email', 'country', 'description', 'is_active'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function auditValues(): array
    {
        return $this->only(['code', 'name', 'type', 'address', 'phone', 'email', 'country', 'description', 'is_active']);
    }

    public function deactivationBlockers(): array
    {
        $n = OperationalSection::query()->where('location_id', $this->id)->active()->count();

        return $n ? ["{$n} active operational section(s) are at this location."] : [];
    }
}
