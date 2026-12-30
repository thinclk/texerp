<?php

namespace App\Modules\Leave\Actions;

use App\Models\User;
use App\Modules\HR\Actions\SaveHrMaster;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Models\LeaveTypeVersion;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveLeaveType extends SaveHrMaster
{
    protected function model(): string
    {
        return LeaveType::class;
    }

    protected function table(): string
    {
        return 'hr_leave_types';
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        $flag = ['sometimes', 'boolean'];
        $days = ['nullable', 'numeric', 'min:0', 'max:366', 'decimal:0,2'];

        return parent::rules($existing, $company) + [
            'pay_type' => ['nullable', Rule::in(array_keys(LeaveType::PAY_TYPES))],
            'paid_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'allows_half_day' => $flag, 'requires_document' => $flag, 'requires_balance' => $flag, 'allow_negative' => $flag, 'counts_off_days' => $flag,
            'employment_category' => ['nullable', Rule::in(['temporary', 'permanent'])],
            'employment_type_id' => ['nullable', 'integer', Rule::exists('hr_employment_types', 'id')],
            'min_service_months' => ['nullable', 'integer', 'min:0', 'max:600'],
            'annual_entitlement' => $days,
            'accrual_method' => ['required', Rule::in(array_keys(LeaveType::ACCRUALS))],
            'carry_forward_max' => $days,
            'carry_forward_expiry_months' => ['nullable', 'integer', 'min:1', 'max:24'],
        ];
    }

    protected function check(Validator $v, array $data, ?OrgModel $existing, Company $company): void
    {
        if (($data['pay_type'] ?? null) === 'partial' && ($data['paid_percent'] ?? null) === null) {
            $v->errors()->add('paid_percent', 'Give the paid percentage.');
        }
    }

    /**
     * A change of policy applies from today; earlier dates keep the previous version. Until a first policy exists
     * (neither pay treatment nor entitlement decided) there is nothing to preserve, so it applies to every date.
     */
    public function execute(User $actor, array $data, ?OrgModel $existing = null): OrgModel
    {
        return DB::transaction(function () use ($actor, $data, $existing) {
            $type = parent::execute($actor, $data, $existing);
            $type = LeaveType::query()->findOrFail($type->id);
            $snapshot = $type->only(LeaveType::POLICY);
            $latest = $type->versions()->get()->last();
            if (! $latest) {
                $type->versions()->create(['effective_from' => '1970-01-01', 'snapshot' => $snapshot]);
            } elseif (($latest->snapshot['pay_type'] ?? null) === null && ($latest->snapshot['annual_entitlement'] ?? null) === null) {
                $latest->fill(['snapshot' => $snapshot])->save();
            } elseif ($latest->snapshot != $snapshot) {
                $version = LeaveTypeVersion::query()->where('leave_type_id', $type->id)->whereDate('effective_from', today())->first()
                    ?? $type->versions()->make(['effective_from' => today()]);
                $version->fill(['snapshot' => $snapshot])->save();
            }

            return $type;
        });
    }
}
