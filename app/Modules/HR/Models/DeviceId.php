<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceId extends Model
{
    protected $table = 'hr_employee_device_ids';

    protected $fillable = ['employee_id', 'device_label', 'identifier', 'is_primary'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }
}
