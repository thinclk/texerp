<?php

namespace App\Modules\Organisation\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialYear extends OrgModel
{
    protected $table = 'financial_years';

    protected $fillable = ['company_id', 'name', 'start_date', 'end_date', 'is_current', 'is_closed'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'is_current' => 'boolean', 'is_closed' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function auditValues(): array
    {
        return [
            'name' => $this->name, 'start_date' => $this->start_date?->toDateString(), 'end_date' => $this->end_date?->toDateString(),
            'is_current' => $this->is_current, 'is_closed' => $this->is_closed,
        ];
    }
}
