<?php

namespace App\Modules\Organisation\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessDivision extends OrgModel
{
    protected $table = 'business_divisions';

    protected $fillable = ['company_id', 'code', 'name', 'classification', 'description', 'is_active'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function auditValues(): array
    {
        return $this->only(['code', 'name', 'classification', 'description', 'is_active']);
    }

    public function deactivationBlockers(): array
    {
        $blockers = [];
        foreach ([
            'operational section(s)' => OperationalSection::class,
            'department(s)' => Department::class,
            'cost centre(s)' => CostCentre::class,
        ] as $label => $model) {
            $n = $model::query()->where('division_id', $this->id)->active()->count();
            if ($n) {
                $blockers[] = "{$n} active {$label} belong to this division.";
            }
        }

        return $blockers;
    }
}
