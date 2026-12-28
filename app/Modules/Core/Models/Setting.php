<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;

/** One row of the `settings` table (id, name, value). Read and written only through Services\Settings. */
class Setting extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'value'];
}
