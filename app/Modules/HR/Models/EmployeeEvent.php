<?php

namespace App\Modules\HR\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeEvent extends Model
{
    public const UPDATED_AT = null;

    public const GENERAL = 'general';

    public const EPF = 'epf';

    public const COMPENSATION = 'compensation';

    protected $table = 'hr_employee_events';

    protected $fillable = ['employee_id', 'event_type', 'visibility', 'effective_date', 'summary', 'details', 'recorded_by'];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'details' => 'array'];
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
