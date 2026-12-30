<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\CompensationAssignment;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\Payroll\Models\SalaryStructure;
use Illuminate\Support\Facades\Gate;

/** Links a salary structure to a compensation record. Finalised slips keep what they were calculated with. */
class AssignSalaryStructure
{
    public function __construct(private readonly EmployeeAccess $access, private readonly AuditLogger $audit) {}

    public function execute(User $actor, CompensationAssignment $assignment, ?int $structureId): void
    {
        Gate::forUser($actor)->authorize('payroll.structures.update');
        $employee = Employee::query()->findOrFail($assignment->employee_id);
        $this->access->ensure($actor, 'hr.compensation.view', $employee);
        $structure = $structureId ? SalaryStructure::query()->where('is_active', true)->findOrFail($structureId) : null;
        $assignment->forceFill(['salary_structure_id' => $structure?->id])->save();
        $this->audit->record('payroll.structure.assigned', $assignment, null, ['structure' => $structure?->code], $actor, $employee->label());
    }
}
