<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Support\ShiftMath;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftType extends HrMaster
{
    protected $table = 'hr_shift_types';

    protected $fillable = ['code', 'name', 'description', 'is_active', 'start_time', 'end_time', 'working_time_rule_id', 'expected_ordinary_minutes'];

    protected function casts(): array
    {
        return parent::casts() + ['expected_ordinary_minutes' => 'integer', 'working_time_rule_id' => 'integer'];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(WorkingTimeRule::class, 'working_time_rule_id');
    }

    public function breaks(): HasMany
    {
        return $this->hasMany(ShiftTypeBreak::class)->orderBy('sequence');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ShiftTypeVersion::class)->orderBy('effective_from');
    }

    public function isOvernight(): bool
    {
        return ShiftMath::isOvernight($this->start_time, $this->end_time);
    }

    public function grossMinutes(): int
    {
        return ShiftMath::duration($this->start_time, $this->end_time);
    }

    public function auditValues(): array
    {
        return [...$this->only($this->fillable), 'working_time_rule_id' => $this->rule?->name];
    }

    public function deactivationBlockers(): array
    {
        $current = ShiftAssignment::query()->active()->where('shift_type_id', $this->id)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', today()))->exists();
        $rostered = RosterEntry::query()->active()->where('shift_type_id', $this->id)->whereDate('date', '>=', today())->exists();

        return $current || $rostered ? ['Employees are currently assigned or rostered to this shift.'] : [];
    }
}
