<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;

class BackgroundEntry extends Model
{
    public const KINDS = [
        'internal' => 'Internal employment history', 'previous_employment' => 'Previous employment',
        'education' => 'Education', 'skill' => 'Skill', 'certification' => 'Certification',
    ];

    protected $table = 'hr_employee_background_entries';

    protected $fillable = ['employee_id', 'kind', 'title', 'organisation', 'from_date', 'to_date', 'details'];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date'];
    }
}
