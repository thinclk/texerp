<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalaryStructure extends Model
{
    protected $table = 'hr_salary_structures';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'effective_to' => 'date', 'is_active' => 'boolean'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StructureLine::class, 'structure_id')->orderBy('sequence')->orderBy('id');
    }
}
