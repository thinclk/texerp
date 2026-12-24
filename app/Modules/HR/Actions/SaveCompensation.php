<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\CompensationAssignment;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeEvent;
use App\Modules\HR\Models\SalaryCalculationType;
use App\Modules\HR\Models\SalaryComponent;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\EmployeeTimeline;
use App\Modules\HR\Support\EmployeeRules;
use App\Modules\Organisation\Services\CompanySettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Adds an effective-dated compensation assignment (a revision). Periods never overlap: an earlier assignment that
 * is still open on the new start date is closed the day before; any other overlap is refused. Earlier assignments
 * are never edited otherwise, so past rates stay exactly as they were. No payroll maths happens here.
 * Amounts are validated as decimal strings and never written to the audit log or the timeline.
 */
class SaveCompensation
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanySettings $companies,
        private readonly EmployeeAccess $access,
        private readonly EmployeeTimeline $timeline,
    ) {}

    /**
     * @param  array{salary_calculation_type_id: int, base_rate: string, effective_from: string, effective_to?: ?string, currency_code?: ?string, revision_reason?: ?string, notes?: ?string, components?: array<int, array{salary_component_id: int, amount: string}>}  $input
     */
    public function execute(User $actor, Employee $employee, array $input): CompensationAssignment
    {
        $this->access->ensure($actor, 'hr.compensation.update', $employee);
        $data = EmployeeRules::normalise($input);
        foreach (['base_rate'] as $k) {
            if (isset($data[$k]) && ! is_string($data[$k])) {
                $data[$k] = (string) $data[$k];
            }
        }
        $v = Validator::make($data, [
            'salary_calculation_type_id' => ['required', 'integer'],
            'currency_code' => ['nullable', 'alpha', 'size:3'],
            'base_rate' => ['required', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'revision_reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'components' => ['nullable', 'array', 'max:30'],
            'components.*.salary_component_id' => ['required', 'integer', 'distinct'],
            'components.*.amount' => ['required', 'regex:/^\d{1,14}(\.\d{1,2})?$/'],
        ], ['base_rate.regex' => 'Enter an amount of up to 4 decimal places.', 'components.*.amount.regex' => 'Enter an amount of up to 2 decimal places.'])->validate();

        $type = SalaryCalculationType::query()->find($v['salary_calculation_type_id']);
        if (! $type || ! $type->is_active) {
            throw ValidationException::withMessages(['salary_calculation_type_id' => 'Select an active salary calculation type.']);
        }
        $components = [];
        foreach ($v['components'] ?? [] as $i => $line) {
            $component = SalaryComponent::query()->find($line['salary_component_id']);
            if (! $component || ! $component->is_active || $component->is_basic) {
                throw ValidationException::withMessages(["components.{$i}.salary_component_id" => 'Select an active allowance or deduction. (The basic salary is the base amount above.)']);
            }
            $components[] = ['salary_component_id' => $component->id, 'amount' => $line['amount']];
        }

        return DB::transaction(function () use ($actor, $employee, $v, $type, $components) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $from = CarbonImmutable::parse($v['effective_from']);
            $to = isset($v['effective_to']) ? CarbonImmutable::parse($v['effective_to']) : null;

            $existing = CompensationAssignment::query()->where('employee_id', $employee->id)->orderBy('effective_from')->get();
            foreach ($existing as $a) {
                $overlaps = $a->effective_from->lte($to ?? CarbonImmutable::parse('9999-12-31')) && ($a->effective_to === null || $a->effective_to->gte($from));
                if (! $overlaps) {
                    continue;
                }
                // Only a still-open structure is closed automatically (by a new open-ended one); a dated period is never rewritten.
                $canClose = $a->effective_to === null && $to === null && $a->effective_from->lt($from);
                if (! $canClose) {
                    throw ValidationException::withMessages(['effective_from' => 'These dates overlap an existing compensation period ('.$a->effective_from->format('j M Y').' – '.($a->effective_to?->format('j M Y') ?? 'open').').']);
                }
                $a->effective_to = $from->subDay()->toDateString();
                $a->save();
            }

            if ($existing->isNotEmpty() && blank($v['revision_reason'] ?? null)) {
                throw ValidationException::withMessages(['revision_reason' => 'Give a reason for the revision.']);
            }

            $assignment = CompensationAssignment::query()->create([
                'employee_id' => $employee->id, 'salary_calculation_type_id' => $type->id,
                'currency_code' => strtoupper($v['currency_code'] ?? $this->companies->currency()),
                'base_rate' => $v['base_rate'], 'effective_from' => $from->toDateString(), 'effective_to' => $to?->toDateString(),
                'revision_reason' => $v['revision_reason'] ?? null, 'notes' => $v['notes'] ?? null, 'created_by' => $actor->id,
            ]);
            foreach ($components as $line) {
                $assignment->components()->create($line);
            }

            $this->timeline->record($employee, 'compensation_revised', ($existing->isEmpty() ? 'Compensation set' : 'Compensation revised').' effective '.$from->format('j M Y'),
                $from, EmployeeEvent::COMPENSATION, actor: $actor);
            $this->audit->record('hr.compensation.revised', $assignment, null, [
                'effective_from' => $from->toDateString(), 'effective_to' => $to?->toDateString(), 'calculation_type' => $type->name,
                'components' => count($components), 'reason' => $v['revision_reason'] ?? null,
            ], $actor, $employee->label());

            return $assignment->load('components.component', 'calculationType');
        });
    }
}
