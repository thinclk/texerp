<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;

/** Sensitive values are encrypted at rest and hidden from serialisation; views show them masked. */
class EmployeeBanking extends Model
{
    protected $table = 'hr_employee_banking';

    protected $fillable = ['employee_id', 'payment_method', 'bank_name', 'bank_branch', 'account_holder_name', 'account_number', 'iban', 'etf_reference', 'tax_id'];

    protected $hidden = ['account_number', 'iban', 'etf_reference', 'tax_id'];

    protected function casts(): array
    {
        return [
            'payment_method' => PaymentMethod::class,
            'account_number' => 'encrypted', 'iban' => 'encrypted', 'etf_reference' => 'encrypted', 'tax_id' => 'encrypted',
        ];
    }

    /** "••••1234": enough to recognise, never enough to use. */
    public static function mask(?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return str_repeat('•', max(strlen($value) - 4, 4)).substr($value, -4);
    }
}
