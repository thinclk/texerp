<?php

namespace App\Modules\HR\Models;

use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Department;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalendarAssignment extends Model
{
    protected $table = 'hr_calendar_assignments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'effective_to' => 'date'];
    }

    public function calendar(): BelongsTo
    {
        return $this->belongsTo(WorkingCalendar::class, 'working_calendar_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(BusinessDivision::class, 'division_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function targetLabel(): string
    {
        return match ($this->scope_type) {
            'division' => 'Division: '.$this->division?->name,
            'department' => 'Department: '.$this->department?->name,
            default => 'Employee: '.$this->employee?->label(),
        };
    }
}
