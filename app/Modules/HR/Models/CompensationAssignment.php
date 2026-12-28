<?php

namespace App\Modules\HR\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompensationAssignment extends Model
{
    protected $table = 'hr_compensation_assignments';

    protected $fillable = ['employee_id', 'salary_calculation_type_id', 'currency_code', 'base_rate', 'effective_from', 'effective_to', 'revision_reason', 'notes', 'created_by'];

    protected $hidden = ['base_rate'];

    protected function casts(): array
    {
        return ['base_rate' => 'decimal:4', 'effective_from' => 'date', 'effective_to' => 'date'];
    }

    public function calculationType(): BelongsTo
    {
        return $this->belongsTo(SalaryCalculationType::class, 'salary_calculation_type_id');
    }

    public function components(): HasMany
    {
        return $this->hasMany(CompensationComponent::class, 'assignment_id');
    }

    public function isCurrent(): bool
    {
        $today = CarbonImmutable::today();

        return $this->effective_from->lte($today) && ($this->effective_to === null || $this->effective_to->gte($today));
    }
}
