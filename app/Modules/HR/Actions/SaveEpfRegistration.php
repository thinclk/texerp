<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Enums\EpfStatus;
use App\Modules\HR\Enums\SeriesKey;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeEpf;
use App\Modules\HR\Models\EmployeeEvent;
use App\Modules\HR\Models\EpfHistory;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\EmployeeTimeline;
use App\Modules\HR\Services\NumberingService;
use App\Modules\HR\Support\EmployeeRules;
use App\Modules\Organisation\Services\CompanySettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Records an employee's EPF registration (separately protected: hr.epf.manage). Works for temporary and
 * permanent employees, any time. It changes ONLY the EPF record: not the employee, code, joining date,
 * device ids or pay. The membership number is a string ("001"), unique in the company, never reused
 * by another employee, and only a human-entered value (a suggestion is never proof of registration).
 */
class SaveEpfRegistration
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanySettings $companies,
        private readonly NumberingService $numbering,
        private readonly EmployeeAccess $access,
        private readonly EmployeeTimeline $timeline,
    ) {}

    /** @param  array{status: string, membership_number?: ?string, effective_date?: ?string, notes?: ?string}  $input */
    public function execute(User $actor, Employee $employee, array $input): EmployeeEpf
    {
        $this->access->ensure($actor, 'hr.epf.manage', $employee);
        $company = $this->companies->requireCurrent();
        $v = Validator::make(EmployeeRules::normalise($input), [
            'status' => ['required', Rule::enum(EpfStatus::class)],
            'membership_number' => ['nullable', 'required_if:status,registered', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-\/]*$/'],
            'effective_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ])->validate();
        $status = EpfStatus::from($v['status']);
        $number = $status === EpfStatus::Registered ? (string) $v['membership_number'] : null; // always a string: leading zeros survive

        try {
            return DB::transaction(function () use ($actor, $employee, $v, $status, $number, $company) {
                $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);

                if ($number !== null) {
                    $heldByOther = EmployeeEpf::query()->where('company_id', $company->id)->where('membership_number', $number)->where('employee_id', '!=', $employee->id)->exists()
                        || EpfHistory::query()->where('company_id', $company->id)->where('membership_number', $number)->where('employee_id', '!=', $employee->id)->exists();
                    if ($heldByOther) {
                        throw ValidationException::withMessages(['membership_number' => 'This EPF membership number is, or once was, held by another employee.']);
                    }
                }

                $current = EmployeeEpf::query()->where('employee_id', $employee->id)->first();
                $before = $current ? ['status' => $current->status, 'membership_number' => $current->membership_number] : ['status' => 'not_registered'];
                $row = $current ?? new EmployeeEpf(['company_id' => $company->id, 'employee_id' => $employee->id]);
                $row->fill(['status' => $status, 'membership_number' => $number, 'effective_date' => $v['effective_date'] ?? null, 'notes' => $v['notes'] ?? null])->save();

                EpfHistory::query()->create([
                    'company_id' => $company->id, 'employee_id' => $employee->id, 'status' => $status, 'membership_number' => $number,
                    'effective_date' => $v['effective_date'] ?? null, 'notes' => $v['notes'] ?? null, 'recorded_by' => $actor->id,
                ]);
                // Only the flag on the employee row; code, joining date and everything else stay as they are.
                Employee::query()->whereKey($employee->id)->update(['epf_registered' => $status === EpfStatus::Registered]);
                if ($number !== null) {
                    $this->numbering->register($company, SeriesKey::EpfNumber, $number);
                }

                $effective = isset($v['effective_date']) ? CarbonImmutable::parse($v['effective_date']) : today();
                $this->timeline->record($employee, 'epf_changed', $status === EpfStatus::Registered ? 'EPF registration recorded' : 'Marked as not EPF registered',
                    $effective, EmployeeEvent::EPF, actor: $actor);
                $this->audit->record('hr.epf.changed', $row, $before, ['status' => $status, 'membership_number' => $number], $actor, $employee->label());

                return $row;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['membership_number' => 'This EPF membership number is already recorded.']);
        }
    }
}
