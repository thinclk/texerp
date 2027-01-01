<?php

namespace App\Modules\Payroll\Models;

use App\Modules\HR\Models\SalaryComponent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StructureLine extends Model
{
    public const METHODS = ['fixed' => 'Fixed amount', 'percent' => 'Percentage', 'formula' => 'Formula'];

    protected $table = 'hr_salary_structure_lines';

    protected $guarded = ['id'];

    public function component(): BelongsTo
    {
        return $this->belongsTo(SalaryComponent::class, 'salary_component_id');
    }
}
