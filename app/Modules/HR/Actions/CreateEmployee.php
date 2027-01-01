<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Enums\EmploymentCategory;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\SeriesKey;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeCode;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\EmployeeOrganisationValidator;
use App\Modules\HR\Services\EmployeeTimeline;
use App\Modules\HR\Services\HrSettings;
use App\Modules\HR\Services\NumberingService;
use App\Modules\HR\Support\EmployeeRules;
use App\Modules\Organisation\Services\CompanySettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates an employee.
 *
 *  - mode "new_hire" (default): ALWAYS a Temporary employee with a generated temporary code, an expected
 *    confirmation date (joining + the configured period) and a "joined" timeline entry.
 *  - mode "existing" (needs hr.employees.enter-existing): enters someone already employed - temporary or
 *    permanent, with their existing code / EPF number / historical dates - and records NO artificial history.
 *  - Never creates a user account. Personal, code and EPF inputs each need their own permission.
 */
class CreateEmployee
{
    /** Columns copied from the validated input onto the employee. */
    private const FIELDS = [
        'salutation', 'first_name', 'middle_name', 'last_name', 'preferred_name', 'company_email', 'employee_number',
        'contract_start_date', 'contract_end_date', 'gender', 'date_of_birth', 'nic_number', 'passport_number', 'nationality',
        'marital_status', 'religion', 'blood_group', 'mobile', 'alternative_phone', 'personal_email', 'current_address', 'permanent_address',
        'location_id', 'division_id', 'section_id', 'department_id', 'designation_id', 'grade_id', 'employment_type_id',
        'reporting_manager_id', 'date_of_joining',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanySettings $companies,
        private readonly NumberingService $numbering,
        private readonly HrSettings $settings,
        private readonly EmployeeAccess $access,
        private readonly EmployeeOrganisationValidator $organisation,
        private readonly EmployeeTimeline $timeline,
        private readonly SaveEpfRegistration $epf,
    ) {}

    public function execute(User $actor, array $input): Employee
    {
        $this->access->ensure($actor, 'hr.employees.create');
        $data = EmployeeRules::normalise($input);
        $existingMode = ($data['mode'] ?? 'new_hire') === 'existing';
        if ($existingMode) {
            $this->access->ensure($actor, 'hr.employees.enter-existing');
        }
        foreach (EmployeeRules::PERSONAL as $field) {
            if (filled($data[$field] ?? null)) {
                $this->access->ensure($actor, 'hr.personal.update');
                break;
            }
        }
        if (filled($data['employee_code'] ?? null)) {
            $this->access->ensure($actor, 'hr.employees.assign-code');
        }
        $epfStatus = $data['epf_status'] ?? null; // null/blank = not recorded (no EPF record is created)
        $wantsEpf = in_array($epfStatus, ['registered', 'not_registered'], true);
        if ($wantsEpf) {
            $this->access->ensure($actor, 'hr.epf.manage');
        }
        if (filled($data['expected_confirmation_date'] ?? null)) {
            $this->access->ensure($actor, 'hr.confirmations.extend');
        }

        $company = $this->companies->requireCurrent();
        $validated = Validator::make($data, [
            ...EmployeeRules::general(),
            ...EmployeeRules::personal(null, $company->id),
            'mode' => ['nullable', Rule::in(['new_hire', 'existing'])],
            'employee_code' => ['nullable', ...EmployeeRules::code()],
            'employment_category' => [$existingMode ? 'required' : 'nullable', Rule::enum(EmploymentCategory::class)],
            'status' => ['nullable', Rule::enum(EmploymentStatus::class)],
            'date_of_joining' => ['required', 'date'],
            'confirmation_date' => ['nullable', 'date', 'after_or_equal:date_of_joining', 'before_or_equal:today'],
            'expected_confirmation_date' => ['nullable', 'date', 'after_or_equal:date_of_joining'],
            'expected_confirmation_reason' => ['nullable', 'string', 'max:500', 'required_with:expected_confirmation_date'],
            'employment_type_id' => ['required', 'integer'],
            'division_id' => ['required', 'integer'],
            'department_id' => ['required', 'integer'],
            'location_id' => ['nullable', 'integer'], 'section_id' => ['nullable', 'integer'], 'designation_id' => ['nullable', 'integer'],
            'grade_id' => ['nullable', 'integer'], 'reporting_manager_id' => ['nullable', 'integer'],
            'epf_status' => ['nullable', Rule::in(['registered', 'not_registered'])],
            'epf_membership_number' => ['nullable', 'string', 'max:40'],
            'epf_effective_date' => ['nullable', 'date'], 'epf_notes' => ['nullable', 'string', 'max:1000'],
        ], [], EmployeeRules::attributes())->validate();

        $category = $existingMode ? EmploymentCategory::from($validated['employment_category']) : EmploymentCategory::Temporary;
        if ($category === EmploymentCategory::Temporary && filled($validated['confirmation_date'] ?? null)) {
            throw ValidationException::withMessages(['confirmation_date' => 'A temporary employee has not been confirmed yet.']);
        }
        $this->organisation->validate($actor, $company, $validated);
        if (filled($validated['employee_number'] ?? null) && Employee::withTrashed()->where('employee_number', $validated['employee_number'])->exists()) {
            throw ValidationException::withMessages(['employee_number' => 'This employee number is already in use.']);
        }

        try {
            return DB::transaction(function () use ($actor, $validated, $company, $category, $existingMode, $wantsEpf) {
                $manual = $validated['employee_code'] ?? null;
                $series = $category === EmploymentCategory::Permanent ? SeriesKey::PermanentEmployee : SeriesKey::TemporaryEmployee;
                if ($manual !== null) {
                    if ($this->numbering->isTaken($company->id, $series, $manual)) {
                        throw ValidationException::withMessages(['employee_code' => 'This employee code is, or once was, assigned to an employee and cannot be used again.']);
                    }
                    $code = $manual;
                } else {
                    $code = $this->numbering->next($company, $series);
                }

                $joining = CarbonImmutable::parse($validated['date_of_joining']);
                $employee = new Employee(Arr::only($validated, self::FIELDS));
                $employee->forceFill([
                    'company_id' => $company->id, 'employee_code' => $code,
                    'display_name' => $this->displayName($validated),
                    'employment_category' => $category,
                    'status' => $existingMode ? EmploymentStatus::from($validated['status'] ?? 'active') : EmploymentStatus::Active,
                    'epf_registered' => false,
                    'confirmation_date' => $category === EmploymentCategory::Permanent ? ($validated['confirmation_date'] ?? null) : null,
                    'expected_confirmation_date' => $category === EmploymentCategory::Temporary
                        ? ($validated['expected_confirmation_date'] ?? $joining->addMonthsNoOverflow($this->settings->confirmationMonths())->toDateString())
                        : null,
                    'created_by' => $actor->id, 'updated_by' => $actor->id,
                ])->save();

                EmployeeCode::query()->create([
                    'company_id' => $company->id, 'employee_id' => $employee->id, 'code' => $code, 'series_key' => $manual === null ? $series->value : null,
                    'is_current' => true, 'assigned_on' => $joining->toDateString(), 'assigned_by' => $actor->id,
                    'reason' => $existingMode ? 'Existing code entered' : 'Assigned on joining',
                ]);
                if ($manual !== null) {
                    $this->numbering->registerEmployeeCode($company, $manual);
                }

                $this->syncChildren($employee, $validated);

                if (! $existingMode) {
                    $this->timeline->record($employee, 'joined', "Joined as a temporary employee ({$code})", $joining, actor: $actor, details: ['code' => $code]);
                    if (filled($validated['expected_confirmation_date'] ?? null)) {
                        $this->timeline->record($employee, 'confirmation_date_adjusted', 'Expected confirmation date set to '.$employee->expected_confirmation_date->format('j M Y').': '.$validated['expected_confirmation_reason'], $joining, actor: $actor);
                    }
                }
                if ($wantsEpf) {
                    $this->epf->execute($actor, $employee, [
                        'status' => $validated['epf_status'], 'membership_number' => $validated['epf_membership_number'] ?? null,
                        'effective_date' => $validated['epf_effective_date'] ?? null, 'notes' => $validated['epf_notes'] ?? null,
                    ]);
                }

                $employee->refresh();
                $this->audit->record('hr.employee.created', $employee, null, $employee->auditValues() + ['mode' => $existingMode ? 'existing employee entered' : 'new hire'], $actor, $employee->label());

                return $employee;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['employee_code' => 'That code or number was taken a moment ago. Please try again.']);
        }
    }

    /** Emergency contacts and device identifiers. */
    private function syncChildren(Employee $employee, array $validated): void
    {
        foreach ($validated['emergency_contacts'] ?? [] as $contact) {
            $employee->emergencyContacts()->create(Arr::only($contact, ['name', 'relationship', 'phone', 'alternative_phone']));
        }
        foreach (array_values($validated['device_ids'] ?? []) as $i => $device) {
            $employee->deviceIds()->create(['device_label' => $device['device_label'] ?? 'default', 'identifier' => $device['identifier'], 'is_primary' => $i === 0]);
        }
    }

    private function displayName(array $v): string
    {
        return trim(implode(' ', array_filter([$v['first_name'] ?? null, $v['middle_name'] ?? null, $v['last_name'] ?? null])));
    }
}
