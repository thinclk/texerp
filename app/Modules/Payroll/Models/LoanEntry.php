<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;

class LoanEntry extends Model
{
    protected $table = 'hr_payroll_loan_entries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'amount' => 'decimal:2'];
    }
}
