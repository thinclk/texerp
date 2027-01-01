<?php

namespace App\Modules\HR\Support;

use Illuminate\Validation\Rule;

/** Shared validation rules (UI and any future API use the same). */
final class EmployeeRules
{
    public const GENDERS = ['male' => 'Male', 'female' => 'Female', 'other' => 'Other'];

    public const MARITAL = ['single' => 'Single', 'married' => 'Married', 'divorced' => 'Divorced', 'widowed' => 'Widowed', 'separated' => 'Separated'];

    public const RELIGIONS = ['buddhism' => 'Buddhism', 'hinduism' => 'Hinduism', 'islam' => 'Islam', 'roman_catholic' => 'Roman Catholic', 'christianity' => 'Christianity', 'other' => 'Other'];

    public const BLOOD = ['A+' => 'A+', 'A-' => 'A-', 'B+' => 'B+', 'B-' => 'B-', 'AB+' => 'AB+', 'AB-' => 'AB-', 'O+' => 'O+', 'O-' => 'O-'];

    public const SALUTATIONS = ['Mr', 'Mrs', 'Ms', 'Miss', 'Dr', 'Rev'];

    /** Fields that need hr.personal.update. */
    public const PERSONAL = [
        'gender', 'date_of_birth', 'nic_number', 'passport_number', 'nationality', 'marital_status', 'religion', 'blood_group',
        'mobile', 'alternative_phone', 'personal_email', 'current_address', 'permanent_address', 'emergency_contacts',
    ];

    public const PHONE = ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-. ]{5,30}$/'];

    /** Field names as the user knows them, for validation messages. */
    public static function attributes(): array
    {
        return [
            'division_id' => 'business division', 'department_id' => 'department', 'employment_type_id' => 'employment type',
            'location_id' => 'factory / location', 'section_id' => 'operational section', 'designation_id' => 'designation',
            'grade_id' => 'employee grade', 'reporting_manager_id' => 'reporting manager', 'nic_number' => 'NIC number',
            'contract_start_date' => 'contract start', 'contract_end_date' => 'contract end', 'epf_membership_number' => 'EPF membership number',
            'emergency_contacts.*.name' => 'emergency contact name', 'emergency_contacts.*.phone' => 'emergency contact telephone',
            'emergency_contacts.*.relationship' => 'emergency contact relationship', 'device_ids.*.identifier' => 'device identifier',
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function general(): array
    {
        return [
            'salutation' => ['nullable', 'string', 'max:20'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'preferred_name' => ['nullable', 'string', 'max:100'],
            'company_email' => ['nullable', 'email:rfc', 'max:150'],
            'employee_number' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\-\/]*$/'],
            'contract_start_date' => ['nullable', 'date'],
            'contract_end_date' => ['nullable', 'date', 'after_or_equal:contract_start_date'],
            'device_ids' => ['nullable', 'array', 'max:10'],
            'device_ids.*.device_label' => ['nullable', 'string', 'max:60'],
            'device_ids.*.identifier' => ['required', 'string', 'max:60'],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function personal(?int $employeeId, int $companyId): array
    {
        return [
            'gender' => ['nullable', Rule::in(array_keys(self::GENDERS))],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'nic_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9]+$/',
                Rule::unique('hr_employees', 'nic_number')->where('company_id', $companyId)->whereNull('deleted_at')->ignore($employeeId)],
            'passport_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9]+$/'],
            'nationality' => ['nullable', 'string', 'max:100'],
            'marital_status' => ['nullable', Rule::in(array_keys(self::MARITAL))],
            'religion' => ['nullable', Rule::in(array_keys(self::RELIGIONS))],
            'blood_group' => ['nullable', Rule::in(array_keys(self::BLOOD))],
            'mobile' => self::PHONE,
            'alternative_phone' => self::PHONE,
            'personal_email' => ['nullable', 'email:rfc', 'max:150'],
            'current_address' => ['nullable', 'string', 'max:1000'],
            'permanent_address' => ['nullable', 'string', 'max:1000'],
            'emergency_contacts' => ['nullable', 'array', 'max:10'],
            'emergency_contacts.*.name' => ['required', 'string', 'max:150'],
            'emergency_contacts.*.relationship' => ['nullable', 'string', 'max:80'],
            'emergency_contacts.*.phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+()\-. ]{5,30}$/'],
            'emergency_contacts.*.alternative_phone' => self::PHONE,
        ];
    }

    /** Employee / series codes that people type. */
    public static function code(): array
    {
        return ['string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\-\/]*$/'];
    }

    /** Trim strings, blank to null. */
    public static function normalise(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
                $data[$key] = $value === '' ? null : $value;
            } elseif (is_array($value)) {
                $data[$key] = self::normalise($value);
            }
        }

        return $data;
    }
}
