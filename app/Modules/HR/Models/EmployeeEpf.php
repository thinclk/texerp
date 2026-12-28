<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Enums\EpfStatus;
use Illuminate\Database\Eloquent\Model;

class EmployeeEpf extends Model
{
    protected $table = 'hr_employee_epf';

    protected $fillable = ['company_id', 'employee_id', 'status', 'membership_number', 'effective_date', 'notes'];

    protected $hidden = ['membership_number', 'notes'];

    protected function casts(): array
    {
        return ['status' => EpfStatus::class, 'effective_date' => 'date'];
    }
}
