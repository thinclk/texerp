<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\TemporaryAssignment;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\EmployeeOrganisationValidator;
use App\Modules\HR\Services\EmployeeTimeline;
use App\Modules\HR\Support\EmployeeRules;
use App\Modules\Organisation\Services\CompanySettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A short-term posting to another division / section / department. Changes NOTHING on the employee: not the home
 * assignment, category, code or EPF. Overlapping postings (cancelled ones excluded) are refused. The division is
 * the one future labour-cost allocation will use.
 */
class CreateTemporaryAssignment
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanySettings $companies,
        private readonly EmployeeAccess $access,
        private readonly EmployeeOrganisationValidator $organisation,
        private readonly EmployeeTimeline $timeline,
    ) {}

    public function execute(User $actor, Employee $employee, array $input): TemporaryAssignment
    {
        $this->access->ensure($actor, 'hr.assignments.create', $employee);
        $v = Validator::make(EmployeeRules::normalise($input), [
            'division_id' => ['required', 'integer'], 'location_id' => ['nullable', 'integer'], 'section_id' => ['nullable', 'integer'], 'department_id' => ['nullable', 'integer'],
            'starts_at' => ['required', 'date'], 'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:500'], 'notes' => ['nullable', 'string', 'max:2000'],
        ])->validate();
        $company = $this->companies->requireCurrent();
        $this->organisation->validate($actor, $company, [
            'division_id' => $v['division_id'], 'location_id' => $v['location_id'] ?? null, 'section_id' => $v['section_id'] ?? null, 'department_id' => $v['department_id'] ?? null,
        ]);

        return DB::transaction(function () use ($actor, $employee, $v) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            if ($employee->status->isLeaver()) {
                throw new DomainException('An employee who has left cannot be assigned.');
            }
            $start = CarbonImmutable::parse($v['starts_at']);
            $end = isset($v['ends_at']) ? CarbonImmutable::parse($v['ends_at']) : null;

            $clash = TemporaryAssignment::query()->where('employee_id', $employee->id)->where('status', '!=', 'cancelled')
                ->where('starts_at', '<', $end ?? CarbonImmutable::parse('9999-12-31'))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $start))->exists();
            if ($clash) {
                throw ValidationException::withMessages(['starts_at' => 'This overlaps another temporary assignment of the same employee.']);
            }

            $assignment = TemporaryAssignment::query()->create([
                'employee_id' => $employee->id, 'location_id' => $v['location_id'] ?? null, 'division_id' => $v['division_id'],
                'section_id' => $v['section_id'] ?? null, 'department_id' => $v['department_id'] ?? null,
                'starts_at' => $start, 'ends_at' => $end, 'reason' => $v['reason'] ?? null, 'notes' => $v['notes'] ?? null,
                'status' => 'active', 'created_by' => $actor->id,
            ]);
            $this->timeline->record($employee, 'temporary_assignment', 'Temporary assignment to '.$assignment->division()->value('name').' from '.$start->format('j M Y').($end ? ' to '.$end->format('j M Y') : ''), $start, actor: $actor, details: ['assignment_id' => $assignment->id]);
            $this->audit->record('hr.assignment.created', $assignment, null, ['division' => $assignment->division()->value('name'), 'starts_at' => $start->toDateTimeString(), 'ends_at' => $end?->toDateTimeString()], $actor, $employee->label());

            return $assignment;
        });
    }
}
