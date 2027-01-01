<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;

class SlipAllocation extends Model
{
    public $timestamps = false;

    protected $table = 'hr_payroll_slip_allocations';

    protected $guarded = ['id'];
}
