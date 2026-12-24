<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Enums\SeriesKey;
use Illuminate\Database\Eloquent\Model;

class NumberingSeries extends Model
{
    protected $table = 'hr_numbering_series';

    protected $fillable = ['company_id', 'series_key', 'prefix', 'digits', 'next_number'];

    protected function casts(): array
    {
        return ['series_key' => SeriesKey::class, 'digits' => 'integer', 'next_number' => 'integer'];
    }

    public function format(int $number): string
    {
        return $this->prefix.str_pad((string) $number, $this->digits, '0', STR_PAD_LEFT);
    }

    /** The numeric part of $code when it belongs to this series, else null. */
    public function numberOf(string $code): ?int
    {
        if ($this->prefix !== '' && ! str_starts_with($code, $this->prefix)) {
            return null;
        }
        $rest = substr($code, strlen($this->prefix));

        return $rest !== '' && ctype_digit($rest) && strlen($rest) >= $this->digits ? (int) $rest : null;
    }
}
