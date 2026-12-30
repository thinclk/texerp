<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;

class StatutoryRule extends Model
{
    public const KINDS = ['contribution' => 'Contribution', 'tax' => 'Income tax'];

    protected $table = 'hr_payroll_statutory_rules';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'is_active' => 'boolean', 'requires_epf_registration' => 'boolean', 'slabs' => 'array'];
    }

    /** @return list<string> */
    public function baseCodes(): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', (string) $this->base_codes))));
    }
}
