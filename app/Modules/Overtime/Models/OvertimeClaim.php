<?php

namespace App\Modules\Overtime\Models;

use App\Models\User;
use App\Modules\Attendance\Models\Record;
use App\Modules\HR\Models\Employee;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Changed only by the overtime Actions. */
class OvertimeClaim extends Model
{
    public const STATUSES = ['detected' => 'Detected', 'reviewed' => 'Reviewed', 'submitted' => 'Pending approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];

    protected $table = 'hr_overtime_claims';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'rule_snapshot' => 'array', 'needs_review' => 'boolean', 'approved_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(Record::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OvertimeEvent::class, 'overtime_claim_id')->orderBy('id');
    }

    /** Employee scope AND the division/department the claim was filed under. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $scope = app(AccessScope::class);
        $query->whereIn('hr_overtime_claims.employee_id', Employee::query()->visibleTo($user)->select('hr_employees.id'));
        $scope->restrictDivisions($query, $user, 'hr_overtime_claims.division_id');

        return $scope->restrictDepartments($query, $user, 'hr_overtime_claims.department_id');
    }
}
