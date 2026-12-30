<?php

namespace App\Modules\Leave\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One day covered by APPROVED leave. */
class LeaveDay extends Model
{
    protected $table = 'hr_leave_days';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'portion' => 'float', 'paid_share' => 'float'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class, 'leave_request_id');
    }
}
