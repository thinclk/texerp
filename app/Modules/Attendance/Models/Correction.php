<?php

namespace App\Modules\Attendance\Models;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A request to correct a day's attendance. Approved requests are applied on top of the raw check-ins, which never change. */
class Correction extends Model
{
    public const TYPES = ['times' => 'IN / OUT times', 'classification' => 'Attendance classification'];

    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];

    /** Classifications a correction may set directly. */
    public const CLASSIFICATIONS = ['present', 'absent', 'half_day'];

    protected $table = 'hr_attendance_corrections';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'proposed_in' => 'immutable_datetime', 'proposed_out' => 'immutable_datetime',
            'original' => 'array', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereIn('hr_attendance_corrections.employee_id', Employee::query()->visibleTo($user)->select('hr_employees.id'));
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
