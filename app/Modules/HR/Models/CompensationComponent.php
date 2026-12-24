<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompensationComponent extends Model
{
    protected $table = 'hr_compensation_components';

    protected $fillable = ['assignment_id', 'salary_component_id', 'amount'];

    protected $hidden = ['amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(SalaryComponent::class, 'salary_component_id');
    }
}
