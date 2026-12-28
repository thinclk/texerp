<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;

class EmergencyContact extends Model
{
    protected $table = 'hr_employee_emergency_contacts';

    protected $fillable = ['employee_id', 'name', 'relationship', 'phone', 'alternative_phone'];
}
