<?php

namespace App\Modules\HR\Models;

use App\Models\User;
use App\Modules\HR\Enums\EpfStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EpfHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'hr_employee_epf_history';

    protected $fillable = ['company_id', 'employee_id', 'status', 'membership_number', 'effective_date', 'notes', 'recorded_by'];

    protected $hidden = ['membership_number', 'notes'];

    protected function casts(): array
    {
        return ['status' => EpfStatus::class, 'effective_date' => 'date'];
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
