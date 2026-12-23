<?php

namespace App\Modules\Organisation\Actions;

use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidatorInstance;

class SaveDepartment extends SaveMasterRecord
{
    protected function model(): string
    {
        return Department::class;
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        $own = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $company->id);

        return [
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('departments', 'code')->where('company_id', $company->id)->ignore($existing?->id)],
            'name' => ['required', 'string', 'max:150'],
            'parent_id' => ['nullable', 'integer', $own('departments')],
            'division_id' => ['nullable', 'integer', $own('business_divisions')],
            'legacy_identifier' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function check(ValidatorInstance $v, array $data, ?OrgModel $existing, Company $company): void
    {
        if (($data['parent_id'] ?? null) === null) {
            return;
        }
        if ($existing?->wouldCreateCycle($data['parent_id'])) {
            $v->errors()->add('parent_id', 'A department cannot be moved under itself or one of its own sub-departments.');

            return;
        }
        $parent = Department::query()->findOrFail($data['parent_id']);
        if (! $parent->is_active && $parent->id !== $existing?->parent_id) {
            $v->errors()->add('parent_id', 'The parent department is inactive.');
        }
        // A department below a division-specific parent stays within that division (blank inherits it).
        if ($parent->division_id !== null && (int) ($data['division_id'] ?? $parent->division_id) !== (int) $parent->division_id) {
            $v->errors()->add('division_id', 'A sub-department must belong to the same business division as its parent.');
        }
    }

    protected function prepare(array $data, ?OrgModel $existing, Company $company): array
    {
        if (($data['parent_id'] ?? null) !== null && ($data['division_id'] ?? null) === null) {
            $data['division_id'] = Department::query()->whereKey($data['parent_id'])->value('division_id');
        }

        return $data;
    }
}
