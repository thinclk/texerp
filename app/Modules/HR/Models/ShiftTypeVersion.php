<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;

class ShiftTypeVersion extends Model
{
    protected $table = 'hr_shift_type_versions';

    protected $fillable = ['shift_type_id', 'effective_from', 'snapshot'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'snapshot' => 'array'];
    }
}
