<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Attendance-interpretation settings used by shifts. Configuration only: no attendance is calculated yet. */
class WorkingTimeRule extends HrMaster
{
    public const PUNCH_METHODS = ['explicit_in_out' => 'Explicit IN and OUT', 'alternating' => 'Alternating punches'];

    public const HOURS_METHODS = ['first_in_last_out' => 'First IN to last OUT', 'matched_intervals' => 'Matched IN/OUT intervals'];

    public const MINUTE_FIELDS = ['late_entry_grace_minutes', 'early_exit_grace_minutes', 'check_in_window_minutes', 'check_out_window_minutes',
        'expected_ordinary_minutes', 'full_day_minutes', 'half_day_minutes', 'absent_below_minutes'];

    public const FLAGS = ['deduct_unpaid_breaks', 'identify_early_overtime', 'identify_late_overtime', 'identify_holiday_overtime', 'overtime_requires_approval'];

    protected $table = 'hr_working_time_rules';

    protected $fillable = ['code', 'name', 'description', 'is_active', 'late_entry_grace_minutes', 'early_exit_grace_minutes', 'check_in_window_minutes',
        'check_out_window_minutes', 'expected_ordinary_minutes', 'full_day_minutes', 'half_day_minutes', 'absent_below_minutes', 'punch_method', 'hours_method',
        'deduct_unpaid_breaks', 'identify_early_overtime', 'identify_late_overtime', 'identify_holiday_overtime', 'overtime_requires_approval'];

    protected function casts(): array
    {
        return parent::casts() + array_fill_keys(self::FLAGS, 'boolean') + array_fill_keys(self::MINUTE_FIELDS, 'integer');
    }

    public function shiftTypes(): HasMany
    {
        return $this->hasMany(ShiftType::class);
    }

    public function deactivationBlockers(): array
    {
        return $this->shiftTypes()->where('is_active', true)->exists() ? ['Active shift types use this rule.'] : [];
    }
}
