<?php

namespace App\Modules\Leave\Models;

use App\Modules\HR\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only balance ledger. */
class LeaveTransaction extends Model
{
    public const TYPES = ['opening' => 'Opening balance', 'allocation' => 'Allocation', 'adjustment' => 'Adjustment', 'consumption' => 'Leave taken',
        'restoration' => 'Leave cancelled', 'carry_forward' => 'Carried forward', 'expiry' => 'Expired'];

    protected $table = 'hr_leave_transactions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'days' => 'float'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }
}
