<?php

namespace App\Modules\Attendance\Models;

use App\Modules\HR\Models\DeviceId;
use App\Modules\HR\Models\HrMaster;
use App\Modules\Organisation\Models\Location;
use App\Modules\Organisation\Models\OperationalSection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A source of check-ins (terminal, export file source, external software). Holds no biometric data. */
class Device extends HrMaster
{
    public const CONNECTION_TYPES = [
        'csv' => 'CSV or USB export', 'poll' => 'Network polling', 'push' => 'Push-based integration',
        'external' => 'External attendance software', 'manual' => 'Manual source',
    ];

    protected $table = 'hr_attendance_devices';

    protected $fillable = ['code', 'name', 'description', 'is_active', 'manufacturer', 'model', 'serial_number', 'location_id', 'section_id',
        'connection_type', 'host', 'port', 'timezone'];

    protected function casts(): array
    {
        return parent::casts() + ['last_synced_at' => 'datetime', 'port' => 'integer', 'location_id' => 'integer', 'section_id' => 'integer'];
    }

    public function auditPrefix(): string
    {
        return 'attendance.';
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(OperationalSection::class, 'section_id');
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(DeviceId::class, 'attendance_device_id');
    }
}
