<?php

namespace App\Modules\Attendance\Models;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One raw check-in as received. The event itself is immutable: only the employee match and the
 * processing status (including a reasoned exclusion) may change, and it is never deleted.
 */
class Punch extends Model
{
    public const TYPES = ['in' => 'IN', 'out' => 'OUT', 'break_in' => 'Break IN', 'break_out' => 'Break OUT', 'unknown' => 'Unknown'];

    public const STATUSES = ['matched' => 'Matched', 'unmatched' => 'Unmatched', 'invalid' => 'Invalid', 'excluded' => 'Excluded'];

    public const SOURCES = ['csv' => 'CSV import', 'manual' => 'Manual entry', 'device' => 'Device'];

    private const MUTABLE = ['employee_id', 'status', 'status_reason', 'excluded_by', 'excluded_at', 'exclusion_reason', 'updated_at'];

    protected $table = 'hr_attendance_punches';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime', 'received_at' => 'datetime', 'excluded_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $punch) {
            if ($changed = array_diff(array_keys($punch->getDirty()), self::MUTABLE)) {
                throw new LogicException('Raw check-ins are immutable: '.implode(', ', $changed));
            }
        });
        static::deleting(fn () => throw new LogicException('Raw check-ins are never deleted.'));
    }

    public function scopeUsable(Builder $query): Builder
    {
        return $query->where('status', 'matched')->whereNotNull('occurred_at');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'attendance_device_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
