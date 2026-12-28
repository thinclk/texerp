<?php

namespace App\Modules\HR\Services;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeGrade;
use App\Modules\HR\Models\EmploymentType;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\Designation;
use App\Modules\Organisation\Models\Location;
use App\Modules\Organisation\Models\OperationalSection;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Checks the organisational relationships of an employee's FINAL state (home assignment): everything
 * belongs to the company, is active (unless unchanged), is consistent (section inside the division and
 * location, department shared or in the division) and the reporting line has no self-reference or cycle.
 * Used by create, update and transfers so the rules are identical everywhere.
 */
class EmployeeOrganisationValidator
{
    public function __construct(private readonly EmployeeAccess $access) {}

    /**
     * @param  array<string, mixed>  $state  location_id, division_id, section_id, department_id, designation_id, grade_id, employment_type_id, reporting_manager_id
     *
     * @throws ValidationException
     */
    public function validate(User $actor, Company $company, array $state, ?Employee $existing = null, bool $checkScope = true): void
    {
        $errors = [];
        $current = fn (string $key) => $existing?->getAttribute($key);
        $find = function (string $class, ?int $id, string $key, bool $companyScoped = true) use (&$errors, $company, $current) {
            if ($id === null) {
                return null;
            }
            $record = $class::query()->find($id);
            if (! $record || ($companyScoped && $record->getAttribute('company_id') !== null && (int) $record->company_id !== $company->id)) {
                $errors[$key][] = 'The selected value does not exist.';

                return null;
            }
            if (! $record->is_active && (int) $current($key) !== $id) {
                $errors[$key][] = 'The selected value is inactive.';
            }

            return $record;
        };

        $divisionId = $this->int($state['division_id'] ?? null);
        $departmentId = $this->int($state['department_id'] ?? null);
        $locationId = $this->int($state['location_id'] ?? null);
        $sectionId = $this->int($state['section_id'] ?? null);

        $division = $divisionId === null ? null : $find(BusinessDivision::class, $divisionId, 'division_id');
        $department = $departmentId === null ? null : $find(Department::class, $departmentId, 'department_id');
        $find(Location::class, $locationId, 'location_id');
        $section = $sectionId === null ? null : $find(OperationalSection::class, $sectionId, 'section_id');
        $find(Designation::class, $this->int($state['designation_id'] ?? null), 'designation_id', false);
        $find(EmployeeGrade::class, $this->int($state['grade_id'] ?? null), 'grade_id', false);
        $find(EmploymentType::class, $this->int($state['employment_type_id'] ?? null), 'employment_type_id', false);

        if ($department && $division && $department->division_id !== null && (int) $department->division_id !== $division->id) {
            $errors['department_id'][] = 'This department belongs to a different business division.';
        }
        if ($section) {
            if ($division && (int) $section->division_id !== $division->id) {
                $errors['section_id'][] = 'This section belongs to a different business division.';
            }
            if ($locationId !== null && (int) $section->location_id !== $locationId) {
                $errors['section_id'][] = 'This section is at a different factory / location.';
            }
        }

        if ($errors === [] && $checkScope) {
            try {
                $this->access->ensureTarget($actor, $division?->id, $department?->id);
            } catch (AuthorizationException $e) {
                $errors['division_id'][] = $e->getMessage();
            }
        }

        $managerId = $this->int($state['reporting_manager_id'] ?? null);
        if ($managerId !== null) {
            $manager = Employee::query()->visibleTo($actor)->where('company_id', $company->id)->find($managerId);
            if (! $manager) {
                $errors['reporting_manager_id'][] = 'The selected manager does not exist or is outside your access scope.';
            } elseif ($existing && $this->createsCycle($existing->id, $manager)) {
                $errors['reporting_manager_id'][] = $manager->id === $existing->id
                    ? 'An employee cannot report to themselves.'
                    : 'That would create a reporting loop (the manager already reports to this employee).';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Does making $manager the manager of $employeeId close a loop? Walks the chain upwards. */
    public function createsCycle(int $employeeId, Employee $manager): bool
    {
        $seen = [];
        $id = $manager->id;
        while ($id !== null) {
            if ($id === $employeeId) {
                return true;
            }
            if (isset($seen[$id])) {
                return true; // pre-existing loop: refuse to add to it
            }
            $seen[$id] = true;
            $id = Employee::withTrashed()->whereKey($id)->value('reporting_manager_id');
        }

        return false;
    }

    private function int(mixed $v): ?int
    {
        return $v === null || $v === '' ? null : (int) $v;
    }
}
