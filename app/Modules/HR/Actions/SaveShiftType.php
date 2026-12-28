<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Services\ShiftVersions;
use App\Modules\HR\Support\BreakRules;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveShiftType extends SaveHrMaster
{
    protected function model(): string
    {
        return ShiftType::class;
    }

    protected function table(): string
    {
        return 'hr_shift_types';
    }

    protected function ids(): array
    {
        return ['working_time_rule_id'];
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        return parent::rules($existing, $company) + [
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'working_time_rule_id' => ['required', 'integer', Rule::exists('hr_working_time_rules', 'id')->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $existing?->working_time_rule_id))],
            'expected_ordinary_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
        ];
    }

    protected function messages(): array
    {
        return ['end_time.different' => 'The end time cannot equal the start time.'];
    }

    protected function check(Validator $v, array $data, ?OrgModel $existing, Company $company): void
    {
        if (! $existing) {
            return;
        }
        // New times must still contain the breaks already defined.
        foreach (BreakRules::problems($data['start_time'], $data['end_time'], $existing->breaks()->get()->toArray()) as $message) {
            $v->errors()->add('end_time', $message);
        }
    }

    public function execute(User $actor, array $data, ?OrgModel $existing = null): OrgModel
    {
        return DB::transaction(function () use ($actor, $data, $existing) {
            $type = parent::execute($actor, $data, $existing);
            app(ShiftVersions::class)->record($type);

            return $type;
        });
    }
}
