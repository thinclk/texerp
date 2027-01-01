<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;

class SlipLine extends Model
{
    public $timestamps = false;

    protected $table = 'hr_payroll_slip_lines';

    protected $guarded = ['id'];
}
