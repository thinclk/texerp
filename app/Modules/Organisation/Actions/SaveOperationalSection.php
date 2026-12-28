<?php

namespace App\Modules\Organisation\Actions;

use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\OperationalSection;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidatorInstance;

class SaveOperationalSection extends SaveMasterRecord
{
    protected function model(): string
    {
        return OperationalSection::class;
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        $own = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $company->id);

        return [
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('operational_sections', 'code')->where('company_id', $company->id)->ignore($existing?->id)],
            'name' => ['required', 'string', 'max:150'],
            'location_id' => ['required', 'integer', $own('locations')],
            'division_id' => ['required', 'integer', $own('business_divisions')],
            'parent_id' => ['nullable', 'integer', $own('operational_sections')],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function check(ValidatorInstance $v, array $data, ?OrgModel $existing, Company $company): void
    {
        if (($data['parent_id'] ?? null) === null) {
            return;
        }
        if ($existing?->wouldCreateCycle($data['parent_id'])) {
            $v->errors()->add('parent_id', 'A section cannot be placed under itself or one of its own sub-sections.');

            return;
        }
        $parent = OperationalSection::query()->findOrFail($data['parent_id']);
        if (! $parent->is_active && $parent->id !== $existing?->parent_id) {
            $v->errors()->add('parent_id', 'The parent section is inactive.');
        }
        if ((int) $parent->location_id !== (int) $data['location_id']) {
            $v->errors()->add('location_id', 'A sub-section must be at the same factory location as its parent.');
        }
        if ((int) $parent->division_id !== (int) $data['division_id']) {
            $v->errors()->add('division_id', 'A sub-section must belong to the same business division as its parent.');
        }
    }
}
