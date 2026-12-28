<?php

namespace App\Modules\HR\Models;

use App\Models\User;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\Designation;
use App\Modules\Organisation\Models\Location;
use App\Modules\Organisation\Models\OperationalSection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeTransfer extends Model
{
    public const PENDING = 'pending';

    public const APPLIED = 'applied';

    public const CANCELLED = 'cancelled';

    /** Transferable dimension => employee column. */
    public const COLUMNS = [
        'location' => 'location_id', 'division' => 'division_id', 'section' => 'section_id',
        'department' => 'department_id', 'designation' => 'designation_id', 'manager' => 'reporting_manager_id',
    ];

    protected $table = 'hr_employee_transfers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'applied_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    public function fromDivision(): BelongsTo
    {
        return $this->belongsTo(BusinessDivision::class, 'from_division_id');
    }

    public function toDivision(): BelongsTo
    {
        return $this->belongsTo(BusinessDivision::class, 'to_division_id');
    }

    public function fromSection(): BelongsTo
    {
        return $this->belongsTo(OperationalSection::class, 'from_section_id');
    }

    public function toSection(): BelongsTo
    {
        return $this->belongsTo(OperationalSection::class, 'to_section_id');
    }

    public function fromDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'from_department_id');
    }

    public function toDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'to_department_id');
    }

    public function fromDesignation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'from_designation_id');
    }

    public function toDesignation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'to_designation_id');
    }

    public function fromManager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'from_manager_id');
    }

    public function toManager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'to_manager_id');
    }
}
