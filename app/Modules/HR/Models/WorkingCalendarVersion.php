<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;

class WorkingCalendarVersion extends Model
{
    protected $table = 'hr_working_calendar_versions';

    protected $fillable = ['working_calendar_id', 'effective_from', 'working_days', 'default_shift_type_id'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'working_days' => 'array', 'default_shift_type_id' => 'integer'];
    }
}
