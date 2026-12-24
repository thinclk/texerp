<?php

namespace App\Modules\Organisation\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\OrgModel;
use App\Modules\Organisation\Services\AccessScope;
use App\Modules\Organisation\Services\CompanySettings;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidatorInstance;

/**
 * Template for creating / updating an Organisation master: authorise (policy incl. the actor's
 * access scope) -> normalise -> validate (rules + hierarchy checks) -> save in a transaction -> audit.
 * UI and any future API call this; nothing here depends on Livewire.
 */
abstract class SaveMasterRecord
{
    public function __construct(
        protected readonly AuditLogger $audit,
        protected readonly CompanySettings $settings,
        protected readonly AccessScope $scope,
    ) {}

    /** @return class-string<OrgModel> */
    abstract protected function model(): string;

    /** @return array<string, array<int, mixed>> */
    abstract protected function rules(?OrgModel $existing, Company $company): array;

    /** Cross-field and hierarchy checks; add errors to the validator. Runs only when the rules passed. */
    protected function check(ValidatorInstance $v, array $data, ?OrgModel $existing, Company $company): void {}

    /** Last chance to fill derived values (e.g. inherit a division from the parent). */
    protected function prepare(array $data, ?OrgModel $existing, Company $company): array
    {
        return $data;
    }

    /** Audit-event prefix, e.g. "org." => org.department.created. */
    protected function auditPrefix(): string
    {
        return 'org.';
    }

    protected function messages(): array
    {
        return [];
    }

    /** Integer foreign-key fields; blank means null. */
    protected function ids(): array
    {
        return ['parent_id', 'division_id', 'location_id'];
    }

    public function execute(User $actor, array $data, ?OrgModel $existing = null): OrgModel
    {
        $class = $this->model();
        Gate::forUser($actor)->authorize($existing ? 'update' : 'create', $existing ?? $class);

        $company = $this->settings->requireCurrent();
        if ($existing && $existing->getAttribute('company_id') !== null && (int) $existing->company_id !== $company->id) {
            throw ValidationException::withMessages(['name' => 'This record belongs to a different company.']);
        }

        $data = $this->normalise($data);
        $validator = Validator::make($data, $this->rules($existing, $company), $this->messages());
        $validator->after(function (ValidatorInstance $v) use ($data, $existing, $company) {
            if ($v->errors()->isEmpty()) {
                $this->check($v, $data, $existing, $company);
            }
        });
        $clean = $this->prepare($validator->validate(), $existing, $company);

        return DB::transaction(function () use ($actor, $class, $clean, $existing, $company) {
            $record = $existing ?? new $class;
            $before = $existing?->auditValues();

            $record->fill(Arr::only($clean, (new $class)->getFillable()));
            if (! $existing && in_array('is_active', $record->getFillable(), true)) {
                $record->is_active = true;
            }
            if (in_array('company_id', $record->getFillable(), true)) {
                $record->company_id = $company->id;
            }

            // A scoped administrator cannot create or move records outside their own scope.
            if (! $this->scope->allowsRecord($actor, $record)) {
                throw ValidationException::withMessages(['division_id' => 'That is outside your own access scope.']);
            }

            $dirty = $record->isDirty();
            $record->save();
            $record->unsetRelations();

            $noun = Str::snake(class_basename($class));
            if (! $existing) {
                $this->audit->record($this->auditPrefix()."{$noun}.created", $record, null, $record->auditValues(), $actor, $record->label());
            } elseif ($dirty) {
                [$old, $new] = $this->audit->diff($before, $record->auditValues());
                $this->audit->record($this->auditPrefix()."{$noun}.updated", $record, $old, $new, $actor, $record->label());
            }

            return $record;
        });
    }

    protected function normalise(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
                $data[$key] = $value === '' ? null : $value;
            }
        }
        foreach ($this->ids() as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $data[$key] === null ? null : (int) $data[$key];
            }
        }
        if (isset($data['code'])) {
            $data['code'] = Str::upper($data['code']);
        }

        return $data;
    }
}
