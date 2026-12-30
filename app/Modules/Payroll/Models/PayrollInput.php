<?php

namespace App\Modules\Payroll\Models;

use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\SalaryComponent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A manual earning or deduction, piece count or commission. Used only once approved. */
class PayrollInput extends Model
{
    public const KINDS = ['earning' => 'Additional earning', 'deduction' => 'Additional deduction', 'piece' => 'Piece quantity', 'commission' => 'Commission'];

    protected $table = 'hr_payroll_inputs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'decimal:2', 'quantity' => 'decimal:3'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(SalaryComponent::class, 'salary_component_id');
    }
}
