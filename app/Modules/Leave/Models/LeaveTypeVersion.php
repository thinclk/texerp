<?php

namespace App\Modules\Leave\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveTypeVersion extends Model
{
    protected $table = 'hr_leave_type_versions';

    protected $fillable = ['leave_type_id', 'effective_from', 'snapshot'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'snapshot' => 'array'];
    }
}
