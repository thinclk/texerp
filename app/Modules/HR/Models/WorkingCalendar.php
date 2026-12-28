<?php

namespace App\Modules\HR\Models;

use App\Modules\Organisation\Models\Company;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A weekly working pattern. The pattern is versioned by date; day_1..day_7 and default_shift_type_id read the
 * latest version so the generic master form can show them.
 */
class WorkingCalendar extends HrMaster
{
    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    protected $table = 'hr_working_calendars';

    protected $fillable = ['company_id', 'code', 'name', 'description', 'is_active'];

    protected function casts(): array
    {
        return parent::casts() + ['is_default' => 'boolean'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(WorkingCalendarVersion::class)->orderBy('effective_from');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(CalendarAssignment::class);
    }

    public function latestVersion(): ?WorkingCalendarVersion
    {
        return $this->versions->last();
    }

    /** @return list<int> */
    public function workingDays(): array
    {
        return $this->latestVersion()?->working_days ?? [];
    }

    public function getAttribute($key)
    {
        if (is_string($key) && preg_match('/^day_([1-7])$/', $key, $m)) {
            return in_array((int) $m[1], $this->workingDays(), true);
        }
        if ($key === 'default_shift_type_id') {
            return $this->latestVersion()?->default_shift_type_id;
        }

        return parent::getAttribute($key);
    }

    public function auditValues(): array
    {
        return [...$this->only($this->fillable), 'working_days' => implode(', ', array_map(fn ($d) => self::WEEKDAYS[$d], $this->workingDays()))];
    }

    public function deactivationBlockers(): array
    {
        if ($this->is_default) {
            return ['This is the company default calendar.'];
        }
        $open = fn ($q) => $q->where(fn ($w) => $w->whereNull('effective_to')->orWhereDate('effective_to', '>=', today()));
        $used = $open($this->assignments())->exists()
            || $open(ShiftAssignment::query()->active()->where('working_calendar_id', $this->id))->exists();

        return $used ? ['This calendar is assigned to a division, department or employee.'] : [];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
