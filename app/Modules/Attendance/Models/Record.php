<?php

namespace App\Modules\Attendance\Models;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The processed attendance of one employee on one date (the date the shift STARTS on). */
class Record extends Model
{
    public const CLASSIFICATIONS = [
        'present' => 'Present', 'absent' => 'Absent', 'half_day' => 'Half Day', 'weekly_off' => 'Weekly Off',
        'public_holiday' => 'Public Holiday', 'company_holiday' => 'Company Holiday', 'rest_day' => 'Scheduled Rest Day',
        'holiday_worked' => 'Holiday Worked', 'unscheduled_work' => 'Unscheduled Work', 'not_employed' => 'Not Employed', 'pending' => 'Pending',
        'paid_leave' => 'Paid Leave', 'unpaid_leave' => 'Unpaid Leave', 'half_day_leave' => 'Half-Day Leave',
    ];

    public const PROCESSING = ['processed' => 'Processed', 'pending' => 'Awaiting data', 'needs_config' => 'Needs configuration'];

    public const REVIEW = ['unreviewed' => 'Unverified', 'needs_review' => 'Needs review', 'verified' => 'Verified'];

    protected $table = 'hr_attendance_records';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date', 'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime',
            'first_in' => 'immutable_datetime', 'last_out' => 'immutable_datetime', 'processed_at' => 'datetime', 'verified_at' => 'datetime',
            'is_late' => 'boolean', 'is_early' => 'boolean', 'exception_codes' => 'array', 'snapshot' => 'array',
        ];
    }

    public function isVerified(): bool
    {
        return $this->review_status === 'verified';
    }

    /** Why payroll may not use this day yet; null = ready. Missing policy is never assumed. */
    public function payrollBlocker(): ?string
    {
        if (! $this->isVerified()) {
            return 'not verified';
        }
        if ($this->classification === 'pending') {
            return 'still pending';
        }
        $rules = $this->snapshot['rules'] ?? [];
        $decidedByTime = $this->schedule_status === 'working' && in_array($this->classification, ['present', 'half_day', 'absent'], true)
            && $this->first_in !== null && ! ($this->snapshot['classified_by_correction'] ?? false);

        return $decidedByTime && ! isset($rules['full_day_minutes']) && ! isset($rules['half_day_minutes']) && ! isset($rules['absent_below_minutes'])
            ? 'attendance thresholds are not configured' : null;
    }

    public function classificationLabel(): string
    {
        return self::CLASSIFICATIONS[$this->classification] ?? $this->classification;
    }

    /** Employee scope AND the division/department the record was filed under. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $scope = app(AccessScope::class);
        $query->whereIn('hr_attendance_records.employee_id', Employee::query()->visibleTo($user)->select('hr_employees.id'));
        $scope->restrictDivisions($query, $user, 'hr_attendance_records.division_id');

        return $scope->restrictDepartments($query, $user, 'hr_attendance_records.department_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(BusinessDivision::class, 'division_id');
    }

    public function workDivision(): BelongsTo
    {
        return $this->belongsTo(BusinessDivision::class, 'work_division_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function workDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'work_department_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(RecordRevision::class, 'attendance_record_id')->orderByDesc('id');
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(AttendanceException::class, 'attendance_record_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
