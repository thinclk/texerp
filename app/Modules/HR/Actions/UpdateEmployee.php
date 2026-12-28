<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\DeviceId;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\EmployeeOrganisationValidator;
use App\Modules\HR\Support\EmployeeRules;
use App\Modules\Organisation\Services\CompanySettings;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Edits an employee's general and personal data. Personal fields need hr.personal.update on top of hr.employees.update.
 * Home assignment (division, department, section, location, designation, manager) is NOT changed here: use
 * TransferEmployee so every move is dated and kept in history. Lifecycle fields have their own Actions.
 */
class UpdateEmployee
{
    private const GENERAL = ['salutation', 'first_name', 'middle_name', 'last_name', 'preferred_name', 'company_email', 'employee_number', 'contract_start_date', 'contract_end_date', 'grade_id', 'employment_type_id'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanySettings $companies,
        private readonly EmployeeAccess $access,
        private readonly EmployeeOrganisationValidator $organisation,
    ) {}

    public function execute(User $actor, Employee $employee, array $input): Employee
    {
        $this->access->ensure($actor, 'hr.employees.update', $employee);
        $data = EmployeeRules::normalise($input);
        $personalTouched = array_values(array_filter(EmployeeRules::PERSONAL, fn ($f) => array_key_exists($f, $data)));
        $canPersonal = $actor->can('hr.personal.update');
        if ($personalTouched !== [] && ! $canPersonal) {
            // Silently ignoring would hide a failed save; a form without personal access never submits these keys.
            $data = Arr::except($data, EmployeeRules::PERSONAL);
            $personalTouched = [];
        }

        $company = $this->companies->requireCurrent();
        $rules = [...EmployeeRules::general(), 'grade_id' => ['nullable', 'integer'], 'employment_type_id' => ['required', 'integer']];
        $rules['employee_number'][] = Rule::unique('hr_employees', 'employee_number')->ignore($employee->id);
        if ($personalTouched !== []) {
            $rules += Arr::only(EmployeeRules::personal($employee->id, $company->id), [...EmployeeRules::PERSONAL, 'emergency_contacts.*.name', 'emergency_contacts.*.relationship', 'emergency_contacts.*.phone', 'emergency_contacts.*.alternative_phone']);
        }
        $validated = Validator::make($data, Arr::only($rules, array_merge(array_keys($data), $this->childRules($data))), [], EmployeeRules::attributes())->validate();

        $this->organisation->validate($actor, $company, [
            'division_id' => $employee->division_id, 'department_id' => $employee->department_id, 'location_id' => $employee->location_id,
            'section_id' => $employee->section_id, 'designation_id' => $employee->designation_id, 'reporting_manager_id' => $employee->reporting_manager_id,
            'grade_id' => $validated['grade_id'] ?? $employee->grade_id, 'employment_type_id' => $validated['employment_type_id'] ?? $employee->employment_type_id,
        ], $employee);

        return DB::transaction(function () use ($actor, $employee, $validated, $personalTouched) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $before = $employee->auditValues() + Arr::only($employee->getAttributes(), ['employee_number', 'company_email', 'grade_id', 'employment_type_id']);

            $employee->fill(Arr::only($validated, [...self::GENERAL, ...EmployeeRules::PERSONAL]));
            if (array_key_exists('first_name', $validated)) {
                $employee->display_name = trim(implode(' ', array_filter([$employee->first_name, $employee->middle_name, $employee->last_name])));
            }
            $changed = array_keys($employee->getDirty());
            $employee->updated_by = $actor->id;
            $employee->save();

            if (array_key_exists('emergency_contacts', $validated) && $personalTouched !== []) {
                $employee->emergencyContacts()->delete();
                foreach ($validated['emergency_contacts'] ?? [] as $contact) {
                    $employee->emergencyContacts()->create(Arr::only($contact, ['name', 'relationship', 'phone', 'alternative_phone']));
                }
                $changed[] = 'emergency_contacts';
            }
            if (array_key_exists('device_ids', $validated)) {
                $this->syncDevices($employee, $validated['device_ids'] ?? []);
            }

            $personal = array_values(array_intersect($changed, EmployeeRules::PERSONAL));
            $general = array_values(array_diff($changed, EmployeeRules::PERSONAL, ['updated_by', 'updated_at']));
            if ($general !== [] || $personal !== []) {
                $employee->refresh();
                [$old, $new] = $this->audit->diff($before, $employee->auditValues() + Arr::only($employee->getAttributes(), ['employee_number', 'company_email', 'grade_id', 'employment_type_id']));
                // Personal values never enter the audit log; only the fact that those fields changed.
                $this->audit->record('hr.employee.updated', $employee, $old, $new + ($personal ? ['personal_fields_changed' => $personal] : []), $actor, $employee->label());
            }

            return $employee;
        });
    }

    /** Rule keys of nested arrays that the validator needs when the parent key is present. */
    private function childRules(array $data): array
    {
        $keys = [];
        if (array_key_exists('device_ids', $data)) {
            array_push($keys, 'device_ids.*.device_label', 'device_ids.*.identifier');
        }
        if (array_key_exists('emergency_contacts', $data)) {
            array_push($keys, 'emergency_contacts.*.name', 'emergency_contacts.*.relationship', 'emergency_contacts.*.phone', 'emergency_contacts.*.alternative_phone');
        }

        return $keys;
    }

    private function syncDevices(Employee $employee, array $devices): void
    {
        $seen = [];
        foreach ($devices as $d) {
            $key = ($d['device_label'] ?? 'default').'|'.$d['identifier'];
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['device_ids' => 'The same device identifier is listed twice.']);
            }
            $seen[$key] = true;
            $taken = DeviceId::query()->where('device_label', $d['device_label'] ?? 'default')->where('identifier', $d['identifier'])->where('employee_id', '!=', $employee->id)->where('is_active', true)->exists();
            if ($taken) {
                throw ValidationException::withMessages(['device_ids' => 'A device identifier is already assigned to another employee.']);
            }
        }
        $employee->deviceIds()->whereNull('attendance_device_id')->where('is_active', true)->delete();
        foreach (array_values($devices) as $i => $d) {
            $employee->deviceIds()->create(['device_label' => $d['device_label'] ?? 'default', 'identifier' => $d['identifier'], 'is_primary' => $i === 0]);
        }
    }
}
