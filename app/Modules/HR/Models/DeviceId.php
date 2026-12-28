<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceId extends Model
{
    protected $table = 'hr_employee_device_ids';

    protected $fillable = ['employee_id', 'attendance_device_id', 'device_label', 'identifier', 'is_primary', 'is_active', 'effective_from', 'effective_to'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'is_active' => 'boolean', 'effective_from' => 'date', 'effective_to' => 'date'];
    }

    protected static function booted(): void
    {
        // An ended mapping frees its identifier for re-issue; the row itself stays as history.
        static::saving(fn (self $m) => $m->active_identifier = ($m->is_active ?? true) ? $m->identifier : null);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
