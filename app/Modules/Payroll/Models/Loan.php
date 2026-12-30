<?php

namespace App\Modules\Payroll\Models;

use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Loan extends Model
{
    public const TYPES = ['advance' => 'Salary advance', 'loan' => 'Loan'];

    public const STATUSES = ['active' => 'Active', 'settled' => 'Settled', 'cancelled' => 'Cancelled'];

    protected $table = 'hr_payroll_loans';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issue_date' => 'date', 'deduct_from' => 'date', 'principal' => 'decimal:2', 'installment' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LoanEntry::class, 'loan_id')->orderBy('id');
    }

    public function balance(): string
    {
        return Money::round(Money::sub(Money::of($this->principal), Money::of((string) $this->entries()->sum('amount'))));
    }
}
