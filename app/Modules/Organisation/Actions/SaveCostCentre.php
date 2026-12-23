<?php

namespace App\Modules\Organisation\Actions;

use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\CostCentre;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidatorInstance;

class SaveCostCentre extends SaveMasterRecord
{
    protected function model(): string
    {
        return CostCentre::class;
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        $own = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $company->id);

        return [
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('cost_centres', 'code')->where('company_id', $company->id)->ignore($existing?->id)],
            'name' => ['required', 'string', 'max:150'],
            'parent_id' => ['nullable', 'integer', $own('cost_centres')],
            'division_id' => ['nullable', 'integer', $own('business_divisions')],
            'is_group' => ['required', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function check(ValidatorInstance $v, array $data, ?OrgModel $existing, Company $company): void
    {
        if ($existing && ! ($data['is_group'] ?? false) && CostCentre::query()->where('parent_id', $existing->id)->exists()) {
            $v->errors()->add('is_group', 'This cost centre has children, so it must stay a group.');
        }
        if (($data['parent_id'] ?? null) === null) {
            return;
        }
        if ($existing?->wouldCreateCycle($data['parent_id'])) {
            $v->errors()->add('parent_id', 'A cost centre cannot be moved under itself or one of its own children.');

            return;
        }
        $parent = CostCentre::query()->findOrFail($data['parent_id']);
        if (! $parent->is_group) {
            $v->errors()->add('parent_id', 'The parent must be a group cost centre.');
        }
        if (! $parent->is_active && $parent->id !== $existing?->parent_id) {
            $v->errors()->add('parent_id', 'The parent cost centre is inactive.');
        }
        if ($parent->division_id !== null && (int) ($data['division_id'] ?? $parent->division_id) !== (int) $parent->division_id) {
            $v->errors()->add('division_id', 'A child cost centre must belong to the same business division as its parent.');
        }
    }

    protected function prepare(array $data, ?OrgModel $existing, Company $company): array
    {
        $data['is_group'] = (bool) $data['is_group'];
        if (($data['parent_id'] ?? null) !== null && ($data['division_id'] ?? null) === null) {
            $data['division_id'] = CostCentre::query()->whereKey($data['parent_id'])->value('division_id');
        }

        return $data;
    }
}
