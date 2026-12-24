<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Enums\EmploymentCategory;
use App\Modules\HR\Enums\SeriesKey;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeCode;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\EmployeeTimeline;
use App\Modules\HR\Services\NumberingService;
use App\Modules\HR\Support\EmployeeRules;
use App\Modules\Organisation\Services\CompanySettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Confirms a temporary employee: category becomes Permanent and a permanent code is issued (or an authorised
 * existing one accepted). It is ALWAYS an explicit action - a passed confirmation date changes nothing.
 * Same employee row, so the id, joining date, number, device ids, user link, EPF, pay, documents and history
 * all stay; the temporary code is kept (ended) in the code history and remains searchable.
 */
class ConfirmEmployment
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanySettings $companies,
        private readonly NumberingService $numbering,
        private readonly EmployeeAccess $access,
        private readonly EmployeeTimeline $timeline,
    ) {}

    /** @param  array{effective_date: string, employee_code?: ?string, notes?: ?string}  $input */
    public function execute(User $actor, Employee $employee, array $input): Employee
    {
        $this->access->ensure($actor, 'hr.confirmations.confirm', $employee);
        $data = EmployeeRules::normalise($input);
        if (filled($data['employee_code'] ?? null)) {
            $this->access->ensure($actor, 'hr.employees.assign-code');
        }
        $company = $this->companies->requireCurrent();
        $v = Validator::make($data, [
            'effective_date' => ['required', 'date', 'before_or_equal:today'],
            'employee_code' => ['nullable', ...EmployeeRules::code()],
            'notes' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        try {
            return DB::transaction(function () use ($actor, $employee, $v, $company) {
                $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
                if (! $employee->isTemporary()) {
                    throw new DomainException('Only a temporary employee can be confirmed.');
                }
                if ($employee->status->isLeaver()) {
                    throw new DomainException('An employee who has left cannot be confirmed.');
                }
                $effective = CarbonImmutable::parse($v['effective_date']);
                if ($effective->lt($employee->date_of_joining)) {
                    throw ValidationException::withMessages(['effective_date' => 'The confirmation date cannot be before the joining date.']);
                }

                $manual = $v['employee_code'] ?? null;
                if ($manual !== null && $this->numbering->isTaken($company->id, SeriesKey::PermanentEmployee, $manual)) {
                    throw ValidationException::withMessages(['employee_code' => 'This employee code is, or once was, assigned to an employee and cannot be used again.']);
                }
                $newCode = $manual ?? $this->numbering->next($company, SeriesKey::PermanentEmployee);
                $oldCode = $employee->employee_code;

                EmployeeCode::query()->where('employee_id', $employee->id)->where('is_current', true)->update(['is_current' => false, 'ended_on' => $effective->toDateString()]);
                EmployeeCode::query()->create([
                    'company_id' => $company->id, 'employee_id' => $employee->id, 'code' => $newCode, 'series_key' => $manual === null ? SeriesKey::PermanentEmployee->value : null,
                    'is_current' => true, 'assigned_on' => $effective->toDateString(), 'assigned_by' => $actor->id, 'reason' => 'Employment confirmed',
                ]);
                if ($manual !== null) {
                    $this->numbering->registerEmployeeCode($company, $manual);
                }

                $employee->forceFill([
                    'employment_category' => EmploymentCategory::Permanent, 'employee_code' => $newCode,
                    'confirmation_date' => $effective->toDateString(), 'updated_by' => $actor->id,
                ])->save();

                $note = $v['notes'] ?? null;
                $this->timeline->record($employee, 'confirmed', "Confirmed as a permanent employee: {$oldCode} → {$newCode}".($note ? " ({$note})" : ''), $effective, actor: $actor, details: ['previous_code' => $oldCode, 'new_code' => $newCode]);
                $this->audit->record('hr.employee.confirmed', $employee,
                    ['category' => 'temporary', 'code' => $oldCode], ['category' => 'permanent', 'code' => $newCode, 'confirmation_date' => $effective->toDateString(), 'notes' => $note],
                    $actor, $employee->label());

                return $employee;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['employee_code' => 'That code was taken a moment ago. Please try again.']);
        }
    }
}
