<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftAssignment extends Model
{
    protected $table = 'hr_shift_assignments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'effective_to' => 'date'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('hr_shift_assignments.status', 'active');
    }

    /** Active assignments that apply on any day between the two dates. */
    public function scopeOverlapping(Builder $query, string $from, ?string $to = null): Builder
    {
        return $query->active()->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('effective_from', '<=', $to));
    }

    /** current | upcoming | ended | cancelled */
    public function phase(): string
    {
        return match (true) {
            $this->status === 'cancelled' => 'cancelled',
            $this->effective_from->isAfter(today()) => 'upcoming',
            $this->effective_to !== null && $this->effective_to->isBefore(today()) => 'ended',
            default => 'current',
        };
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shiftType(): BelongsTo
    {
        return $this->belongsTo(ShiftType::class);
    }

    public function calendar(): BelongsTo
    {
        return $this->belongsTo(WorkingCalendar::class, 'working_calendar_id');
    }
}
