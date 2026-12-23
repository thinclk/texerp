<?php

namespace App\Modules\Organisation\Models;

use App\Modules\Organisation\Models\Concerns\IsHierarchical;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Department extends OrgModel
{
    use IsHierarchical;

    protected $table = 'departments';

    protected $fillable = ['company_id', 'parent_id', 'division_id', 'code', 'name', 'legacy_identifier', 'description', 'is_active'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(BusinessDivision::class, 'division_id');
    }

    public function auditValues(): array
    {
        return [
            'code' => $this->code, 'name' => $this->name, 'parent' => $this->parent?->name, 'division' => $this->division?->name,
            'legacy_identifier' => $this->legacy_identifier, 'description' => $this->description, 'is_active' => $this->is_active,
        ];
    }

    public function deactivationBlockers(): array
    {
        $n = static::query()->where('parent_id', $this->id)->active()->count();

        return $n ? ["{$n} active sub-department(s) sit below this department."] : [];
    }
}
