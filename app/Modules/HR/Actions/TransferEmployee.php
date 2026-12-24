<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeTransfer;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\EmployeeOrganisationValidator;
use App\Modules\HR\Services\TransferApplier;
use App\Modules\HR\Support\EmployeeRules;
use App\Modules\Organisation\Models\OperationalSection;
use App\Modules\Organisation\Services\CompanySettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Permanent transfer of the home assignment. A blank target means "unchanged". Dated today or earlier it applies
 * at once; a future date stays pending and is applied by ApplyDueTransfers on that day, so nothing changes early.
 * No approval workflow yet: an authorised user records and applies it.
 */
class TransferEmployee
{
    public function __construct(
        private readonly CompanySettings $companies,
        private readonly EmployeeAccess $access,
        private readonly EmployeeOrganisationValidator $organisation,
        private readonly TransferApplier $applier,
    ) {}

    /** @param  array{effective_date: string, reason?: ?string, location_id?: ?int, division_id?: ?int, section_id?: ?int, department_id?: ?int, designation_id?: ?int, reporting_manager_id?: ?int}  $input */
    public function execute(User $actor, Employee $employee, array $input): EmployeeTransfer
    {
        $this->access->ensure($actor, 'hr.transfers.create', $employee);
        $data = EmployeeRules::normalise($input);
        $v = Validator::make($data, [
            'effective_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
            'location_id' => ['nullable', 'integer'], 'division_id' => ['nullable', 'integer'], 'section_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'], 'designation_id' => ['nullable', 'integer'], 'reporting_manager_id' => ['nullable', 'integer'],
        ])->validate();
        $company = $this->companies->requireCurrent();

        $transfer = DB::transaction(function () use ($actor, $employee, $v, $company) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            if ($employee->status->isLeaver()) {
                throw new DomainException('An employee who has left cannot be transferred.');
            }
            $effective = CarbonImmutable::parse($v['effective_date']);
            if ($effective->lt($employee->date_of_joining)) {
                throw ValidationException::withMessages(['effective_date' => 'A transfer cannot be dated before the joining date.']);
            }

            $final = [];
            foreach (EmployeeTransfer::COLUMNS as $dimension => $column) {
                $requested = $v[$column] ?? null;
                $final[$column] = $requested !== null ? (int) $requested : $employee->{$column};
            }
            // A moved employee cannot keep a section that belongs to the old division / factory.
            if (($v['section_id'] ?? null) === null && $employee->section_id) {
                $section = OperationalSection::query()->find($employee->section_id);
                if ($section && ((int) $section->division_id !== (int) $final['division_id'] || ((int) $final['location_id'] && (int) $section->location_id !== (int) $final['location_id']))) {
                    $final['section_id'] = null;
                }
            }
            if ($final === $employee->only(array_values(EmployeeTransfer::COLUMNS))) {
                throw ValidationException::withMessages(['division_id' => 'Choose at least one thing to change.']);
            }
            $this->organisation->validate($actor, $company, $final + ['grade_id' => $employee->grade_id, 'employment_type_id' => $employee->employment_type_id], $employee);

            $row = ['employee_id' => $employee->id, 'effective_date' => $effective->toDateString(), 'status' => EmployeeTransfer::PENDING, 'reason' => $v['reason'] ?? null, 'created_by' => $actor->id];
            foreach (EmployeeTransfer::COLUMNS as $dimension => $column) {
                $row["from_{$dimension}_id"] = $employee->{$column};
                $row["to_{$dimension}_id"] = $final[$column];
            }

            return EmployeeTransfer::query()->create($row);
        });

        if (! $transfer->effective_date->isFuture()) {
            $this->applier->apply($transfer->id, $actor);
        }

        return $transfer->refresh();
    }
}
