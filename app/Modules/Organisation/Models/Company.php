<?php

namespace App\Modules\Organisation\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends OrgModel
{
    protected $table = 'companies';

    protected $fillable = [
        'code', 'name', 'registration_number', 'tax_references', 'address', 'phone', 'email', 'website',
        'country', 'currency_code', 'timezone', 'fy_start_month', 'fy_start_day', 'is_active',
    ];

    protected function casts(): array
    {
        return parent::casts() + ['accounting_locked_at' => 'datetime', 'fy_start_month' => 'integer', 'fy_start_day' => 'integer'];
    }

    public function isAccountingLocked(): bool
    {
        return $this->accounting_locked_at !== null;
    }

    public function auditValues(): array
    {
        return $this->only($this->fillable);
    }

    public function financialYears(): HasMany
    {
        return $this->hasMany(FinancialYear::class);
    }
}
