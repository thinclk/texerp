<?php

namespace App\Modules\Attendance\Models;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceException extends Model
{
    public const TYPES = [
        'missing_in' => 'Missing IN', 'missing_out' => 'Missing OUT', 'no_punches' => 'No check-ins', 'unknown_employee' => 'Unknown employee',
        'invalid_sequence' => 'Invalid punch sequence', 'unmatched_punch' => 'Unmatched punch', 'duplicate_punch' => 'Duplicate punch',
        'unassigned_shift' => 'Unassigned shift', 'late_entry' => 'Late entry', 'early_exit' => 'Early exit',
        'unscheduled' => 'Unscheduled attendance', 'holiday_discrepancy' => 'Holiday-work discrepancy',
        'missing_config' => 'Missing working-time configuration', 'conflicting_shift' => 'Conflicting shift association',
        'division_unresolved' => 'Working division unclear', 'incomplete' => 'Incomplete processing',
        'unclassified_gap' => 'Unexplained time away', 'leave_conflict' => 'Work on a leave day', 'half_leave_absent' => 'Half-day leave, other half missing',
    ];

    public const STATUSES = ['open' => 'Open', 'under_review' => 'Under Review', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed'];

    /** Statuses that still need attention (and, when critical, block verification). */
    public const UNRESOLVED = ['open', 'under_review'];

    protected $table = 'hr_attendance_exceptions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'reviewed_at' => 'datetime'];
    }

    /** Employee exceptions follow the employee scope; employee-less ones need the unmatched permission and no restriction. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $unmatched = $user->can('attendance.checkins.unmatched') && app(AccessScope::class)->isUnrestricted($user);

        return $query->where(function (Builder $q) use ($user, $unmatched) {
            $q->whereIn('hr_attendance_exceptions.employee_id', Employee::query()->visibleTo($user)->select('hr_employees.id'));
            if ($unmatched) {
                $q->orWhereNull('hr_attendance_exceptions.employee_id');
            }
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(Record::class, 'attendance_record_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
