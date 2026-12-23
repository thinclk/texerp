<?php

namespace App\Modules\Organisation\Models;

use App\Modules\Organisation\Models\Concerns\IsHierarchical;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationalSection extends OrgModel
{
    use IsHierarchical;

    protected $table = 'operational_sections';

    protected $fillable = ['company_id', 'location_id', 'division_id', 'parent_id', 'code', 'name', 'description', 'is_active'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(BusinessDivision::class, 'division_id');
    }

    public function auditValues(): array
    {
        return [
            'code' => $this->code, 'name' => $this->name,
            'location' => $this->location?->name, 'division' => $this->division?->name, 'parent' => $this->parent?->name,
            'description' => $this->description, 'is_active' => $this->is_active,
        ];
    }

    public function deactivationBlockers(): array
    {
        $n = static::query()->where('parent_id', $this->id)->active()->count();

        return $n ? ["{$n} active sub-section(s) sit below this section."] : [];
    }
}
