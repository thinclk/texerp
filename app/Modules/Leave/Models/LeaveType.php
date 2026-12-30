<?php

namespace App\Modules\Leave\Models;

use App\Modules\HR\Models\HrMaster;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveType extends HrMaster
{
    public const PAY_TYPES = ['paid' => 'Paid', 'unpaid' => 'Unpaid', 'partial' => 'Partly paid'];

    public const ACCRUALS = ['annual' => 'Granted once a year', 'monthly' => 'Accrues monthly'];

    /** Fields that make up the dated policy. */
    public const POLICY = ['pay_type', 'paid_percent', 'allows_half_day', 'requires_document', 'requires_balance', 'allow_negative', 'counts_off_days',
        'employment_category', 'employment_type_id', 'min_service_months', 'annual_entitlement', 'accrual_method', 'carry_forward_max', 'carry_forward_expiry_months'];

    protected $table = 'hr_leave_types';

    protected $fillable = ['code', 'name', 'description', 'is_active', ...self::POLICY];

    protected function casts(): array
    {
        return parent::casts() + ['allows_half_day' => 'boolean', 'requires_document' => 'boolean', 'requires_balance' => 'boolean', 'allow_negative' => 'boolean', 'counts_off_days' => 'boolean'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(LeaveTypeVersion::class)->orderBy('effective_from');
    }

    /** The policy in force on a date. @return array<string, mixed> */
    public function policyOn(string $date): array
    {
        $version = $this->versions()->whereDate('effective_from', '<=', $date)->get()->last();

        return $version?->snapshot ?? $this->only(self::POLICY);
    }

    /** Share of the day that is paid; null while the company has not decided. */
    public static function paidShare(array $policy): ?float
    {
        return match ($policy['pay_type'] ?? null) {
            'paid' => 1.0,
            'unpaid' => 0.0,
            'partial' => isset($policy['paid_percent']) ? ((int) $policy['paid_percent']) / 100 : null,
            default => null,
        };
    }
}
