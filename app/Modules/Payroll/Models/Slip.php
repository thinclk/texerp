<?php

namespace App\Modules\Payroll\Models;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A salary slip. A finalised slip is a snapshot and is never recalculated. */
class Slip extends Model
{
    protected $table = 'hr_payroll_slips';

    protected $guarded = ['id'];

    /** Amounts stay out of anything that serialises a model. */
    protected $hidden = ['basic', 'overtime', 'gross', 'deductions', 'net', 'employer', 'cost', 'snapshot'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'paid_at' => 'datetime', 'snapshot' => 'array', 'blockers' => 'array', 'warnings' => 'array',
            'basic' => 'decimal:2', 'overtime' => 'decimal:2', 'gross' => 'decimal:2', 'deductions' => 'decimal:2', 'net' => 'decimal:2', 'employer' => 'decimal:2', 'cost' => 'decimal:2'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SlipLine::class, 'slip_id')->orderBy('id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SlipAllocation::class, 'slip_id');
    }

    /** Employee scope AND the division/department the slip was filed under. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $scope = app(AccessScope::class);
        $query->whereIn('hr_payroll_slips.employee_id', Employee::query()->visibleTo($user)->select('hr_employees.id'));
        $scope->restrictDivisions($query, $user, 'hr_payroll_slips.division_id');

        return $scope->restrictDepartments($query, $user, 'hr_payroll_slips.department_id');
    }
}
