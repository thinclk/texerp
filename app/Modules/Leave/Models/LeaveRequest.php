<?php

namespace App\Modules\Leave\Models;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A request for leave. Changed only by the leave Actions. */
class LeaveRequest extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn', 'cancelled' => 'Cancelled'];

    public const HALVES = ['first' => 'First half', 'second' => 'Second half'];

    protected $table = 'hr_leave_requests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date', 'days' => 'float', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function leaveDays(): HasMany
    {
        return $this->hasMany(LeaveDay::class, 'leave_request_id')->orderBy('date');
    }

    /** With leave.requests.view: the employees in scope. Otherwise only the user's own employee record. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->can('leave.requests.view')
            ? Employee::query()->visibleTo($user)->select('hr_employees.id')
            : Employee::query()->where('user_id', $user->id)->select('hr_employees.id');

        return $query->whereIn('hr_leave_requests.employee_id', $ids);
    }

    public function period(): string
    {
        return $this->from_date->equalTo($this->to_date)
            ? $this->from_date->format('j M Y').($this->half ? ' · '.self::HALVES[$this->half] : '')
            : $this->from_date->format('j M Y').' – '.$this->to_date->format('j M Y');
    }
}
