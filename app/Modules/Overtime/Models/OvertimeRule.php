<?php

namespace App\Modules\Overtime\Models;

use App\Modules\HR\Models\HrMaster;

/** A dated rule. To change a policy, add a rule with a later date; claims keep their own snapshot. */
class OvertimeRule extends HrMaster
{
    public const CATEGORIES = ['before_shift' => 'Before the shift', 'after_shift' => 'After the shift', 'rest_day' => 'Rest day', 'holiday' => 'Holiday'];

    public const ROUNDING = ['down' => 'Round down', 'nearest' => 'Round to nearest', 'up' => 'Round up'];

    public const POLICY = ['category', 'effective_from', 'division_id', 'employment_type_id', 'minimum_minutes', 'grace_minutes', 'rounding_minutes', 'rounding_mode', 'max_daily_minutes', 'multiplier'];

    protected $table = 'hr_overtime_rules';

    protected $fillable = ['code', 'name', 'description', 'is_active', ...self::POLICY];

    protected function casts(): array
    {
        return parent::casts() + ['effective_from' => 'date:Y-m-d', 'multiplier' => 'decimal:2'];
    }

    /** Detected minutes after grace, minimum, rounding and the daily maximum. */
    public function claimable(int $minutes): int
    {
        if ($minutes <= (int) $this->grace_minutes || $minutes < (int) $this->minimum_minutes) {
            return 0;
        }
        if ($step = (int) $this->rounding_minutes) {
            $minutes = match ($this->rounding_mode) {
                'up' => intdiv($minutes + $step - 1, $step) * $step,
                'nearest' => intdiv($minutes + intdiv($step, 2), $step) * $step,
                default => intdiv($minutes, $step) * $step,
            };
        }

        return $this->max_daily_minutes !== null ? min($minutes, (int) $this->max_daily_minutes) : $minutes;
    }
}
