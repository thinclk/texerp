<?php

namespace App\Modules\Overtime\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OvertimeEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'hr_overtime_events';

    protected $guarded = ['id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
