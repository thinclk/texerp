<?php

namespace App\Modules\Attendance\Events;

use App\Modules\Attendance\Models\Record;

/** A daily record was (re)calculated, verified or reopened. */
class AttendanceRecordRevised
{
    public function __construct(public readonly Record $record, public readonly string $event) {}
}
