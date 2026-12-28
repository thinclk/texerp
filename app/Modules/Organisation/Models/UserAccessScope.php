<?php

namespace App\Modules\Organisation\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAccessScope extends Model
{
    public const ALL = 'all';

    public const RESTRICTED = 'restricted';

    protected $table = 'user_access_scopes';

    protected $fillable = ['user_id', 'division_mode', 'department_mode'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
