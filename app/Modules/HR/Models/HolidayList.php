<?php

namespace App\Modules\HR\Models;

use App\Modules\Organisation\Models\Company;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HolidayList extends HrMaster
{
    protected $table = 'hr_holiday_lists';

    protected $fillable = ['company_id', 'code', 'name', 'description', 'is_active', 'starts_on', 'ends_on'];

    protected function casts(): array
    {
        return parent::casts() + ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(Holiday::class)->orderBy('date');
    }

    public function auditValues(): array
    {
        return [...$this->only(['code', 'name', 'description', 'is_active']), 'starts_on' => $this->starts_on?->toDateString(), 'ends_on' => $this->ends_on?->toDateString()];
    }

    public function deactivationBlockers(): array
    {
        return $this->holidays()->whereDate('date', '<', today())->exists() ? ['Its past holidays are part of the schedule history.'] : [];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
