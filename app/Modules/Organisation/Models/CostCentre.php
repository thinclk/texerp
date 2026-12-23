<?php

namespace App\Modules\Organisation\Models;

use App\Modules\Organisation\Models\Concerns\IsHierarchical;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CostCentre extends OrgModel
{
    use IsHierarchical;

    protected $table = 'cost_centres';

    protected $fillable = ['company_id', 'parent_id', 'division_id', 'code', 'name', 'is_group', 'description', 'is_active'];

    protected function casts(): array
    {
        return parent::casts() + ['is_group' => 'boolean'];
    }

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
            'type' => $this->is_group ? 'Group' : 'Posting', 'description' => $this->description, 'is_active' => $this->is_active,
        ];
    }

    public function deactivationBlockers(): array
    {
        $n = static::query()->where('parent_id', $this->id)->active()->count();

        return $n ? ["{$n} active cost centre(s) sit below this one."] : [];
    }
}
