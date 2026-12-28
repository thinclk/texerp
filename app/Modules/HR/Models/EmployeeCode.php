<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeCode extends Model
{
    protected $table = 'hr_employee_codes';

    protected $fillable = ['company_id', 'employee_id', 'code', 'series_key', 'is_current', 'assigned_on', 'ended_on', 'reason', 'assigned_by'];

    protected function casts(): array
    {
        return ['is_current' => 'boolean', 'assigned_on' => 'date', 'ended_on' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
