<?php

namespace App\Modules\Attendance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Append-only history of a daily record. */
class RecordRevision extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'hr_attendance_record_revisions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Attendance revisions are immutable.'));
        static::deleting(fn () => throw new LogicException('Attendance revisions are never deleted.'));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
