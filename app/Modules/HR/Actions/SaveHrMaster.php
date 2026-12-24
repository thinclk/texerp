<?php

namespace App\Modules\HR\Actions;

use App\Modules\Organisation\Actions\SaveMasterRecord;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Validation\Rule;

/** Save action of the simple HR masters (code, name, description). Authorisation: hr.masters.* through the master policy. */
abstract class SaveHrMaster extends SaveMasterRecord
{
    abstract protected function table(): string;

    protected function auditPrefix(): string
    {
        return 'hr.';
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        $table = $this->table();

        return [
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique($table, 'code')->ignore($existing?->id)],
            'name' => ['required', 'string', 'max:150', Rule::unique($table, 'name')->ignore($existing?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
