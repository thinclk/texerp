<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Holiday extends Model
{
    public const TYPES = ['public' => 'Public holiday', 'company' => 'Company holiday', 'weekly_off' => 'Weekly off', 'working_day' => 'Working day (exception)'];

    protected $table = 'hr_holidays';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(HolidayList::class, 'holiday_list_id');
    }

    public function calendar(): BelongsTo
    {
        return $this->belongsTo(WorkingCalendar::class, 'working_calendar_id');
    }
}
