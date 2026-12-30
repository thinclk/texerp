<?php

namespace App\Modules\Payroll\Models;

use App\Models\User;
use App\Modules\Organisation\Models\BusinessDivision;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'finalised' => 'Finalised', 'reversed' => 'Reversed'];

    protected $table = 'hr_payroll_runs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'finalised_at' => 'datetime', 'reversed_at' => 'datetime'];
    }

    public function slips(): HasMany
    {
        return $this->hasMany(Slip::class, 'run_id');
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(BusinessDivision::class, 'division_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function label(): string
    {
        return $this->period_start->format('j M Y').' – '.$this->period_end->format('j M Y');
    }
}
