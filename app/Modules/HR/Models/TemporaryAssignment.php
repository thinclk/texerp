<?php

namespace App\Modules\HR\Models;

use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\Location;
use App\Modules\Organisation\Models\OperationalSection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Short-term work elsewhere. Not the "Temporary" employment category. */
class TemporaryAssignment extends Model
{
    protected $table = 'hr_temporary_assignments';

    protected $fillable = ['employee_id', 'location_id', 'division_id', 'section_id', 'department_id', 'starts_at', 'ends_at', 'reason', 'status', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(BusinessDivision::class, 'division_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(OperationalSection::class, 'section_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** upcoming | current | ended | cancelled */
    public function phase(): string
    {
        return match (true) {
            $this->status === 'cancelled' => 'cancelled',
            $this->starts_at->isFuture() => 'upcoming',
            $this->ends_at !== null && $this->ends_at->isPast() => 'ended',
            default => 'current',
        };
    }
}
