<?php

namespace App\Modules\HR\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A dated override of one employee's schedule. Revisions are kept (superseded / cancelled), never edited in place. */
class RosterEntry extends Model
{
    protected $table = 'hr_roster_entries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'is_holiday_work' => 'boolean', 'closed_at' => 'datetime'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('hr_roster_entries.status', 'active');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shiftType(): BelongsTo
    {
        return $this->belongsTo(ShiftType::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
