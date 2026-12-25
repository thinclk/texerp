<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;

class ShiftTypeBreak extends Model
{
    protected $table = 'hr_shift_type_breaks';

    protected $fillable = ['shift_type_id', 'name', 'sequence', 'duration_minutes', 'start_time', 'end_time', 'is_paid', 'is_active'];

    protected function casts(): array
    {
        return ['sequence' => 'integer', 'duration_minutes' => 'integer', 'is_paid' => 'boolean', 'is_active' => 'boolean'];
    }
}
