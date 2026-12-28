<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\HR\Models\WorkingTimeRule;
use App\Modules\HR\Services\ShiftVersions;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveWorkingTimeRule extends SaveHrMaster
{
    protected function model(): string
    {
        return WorkingTimeRule::class;
    }

    protected function table(): string
    {
        return 'hr_working_time_rules';
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        $rules = parent::rules($existing, $company);
        foreach (['late_entry_grace_minutes', 'early_exit_grace_minutes', 'check_in_window_minutes', 'check_out_window_minutes'] as $field) {
            $rules[$field] = ['required', 'integer', 'min:0', 'max:720'];
        }
        foreach (['expected_ordinary_minutes', 'full_day_minutes', 'half_day_minutes', 'absent_below_minutes'] as $field) {
            $rules[$field] = ['nullable', 'integer', 'min:1', 'max:1440'];
        }
        foreach (WorkingTimeRule::FLAGS as $flag) {
            $rules[$flag] = ['sometimes', 'boolean'];
        }

        return $rules + [
            'punch_method' => ['nullable', Rule::in(array_keys(WorkingTimeRule::PUNCH_METHODS))],
            'hours_method' => ['nullable', Rule::in(array_keys(WorkingTimeRule::HOURS_METHODS))],
        ];
    }

    protected function check(Validator $v, array $data, ?OrgModel $existing, Company $company): void
    {
        $half = $data['half_day_minutes'] ?? null;
        $full = $data['full_day_minutes'] ?? null;
        if ($half !== null && $full !== null && (int) $half >= (int) $full) {
            $v->errors()->add('half_day_minutes', 'The half-day threshold must be below the full-day threshold.');
        }
    }

    public function execute(User $actor, array $data, ?OrgModel $existing = null): OrgModel
    {
        return DB::transaction(function () use ($actor, $data, $existing) {
            $rule = parent::execute($actor, $data, $existing);
            $versions = app(ShiftVersions::class);
            foreach ($rule->shiftTypes()->get() as $type) {
                $versions->record($type);
            }

            return $rule;
        });
    }
}
