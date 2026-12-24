<?php

namespace App\Modules\HR\Services;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeTransfer;
use Illuminate\Support\Facades\DB;

/**
 * Applies ONE pending transfer to the employee's home assignment. Idempotent: the transfer row is locked and only a
 * "pending" one is applied, so running it twice (or two workers at once) can never apply or log it twice.
 */
class TransferApplier
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EmployeeTimeline $timeline,
        private readonly EmployeeOrganisationValidator $organisation,
    ) {}

    public function apply(int $transferId, ?User $actor = null): bool
    {
        return DB::transaction(function () use ($transferId, $actor) {
            $transfer = EmployeeTransfer::query()->lockForUpdate()->find($transferId);
            if (! $transfer || $transfer->status !== EmployeeTransfer::PENDING || $transfer->effective_date->isFuture()) {
                return false;
            }
            $employee = Employee::query()->lockForUpdate()->find($transfer->employee_id);
            if (! $employee) {
                return false;
            }

            if ($transfer->to_manager_id && $this->organisation->createsCycle($employee->id, Employee::query()->findOrFail($transfer->to_manager_id))) {
                $transfer->forceFill(['status' => EmployeeTransfer::CANCELLED, 'reason' => trim(($transfer->reason ?? '').' [Cancelled automatically: it would have created a reporting loop.]')])->save();

                return false;
            }

            $labels = [];
            foreach (EmployeeTransfer::COLUMNS as $dimension => $column) {
                $transfer->{"from_{$dimension}_id"} = $employee->{$column}; // snapshot at the moment of the move
                $new = $transfer->{"to_{$dimension}_id"};
                if ((int) $employee->{$column} !== (int) $new) {
                    $labels[] = $dimension;
                }
                $employee->{$column} = $new;
            }
            $employee->updated_by = $transfer->created_by;
            $employee->save();
            $transfer->forceFill(['status' => EmployeeTransfer::APPLIED, 'applied_at' => now()])->save();

            $designationChanged = in_array('designation', $labels, true);
            $this->timeline->record($employee, 'transferred', 'Permanent transfer: '.($labels ? implode(', ', $labels).' changed' : 'recorded').($transfer->reason ? " ({$transfer->reason})" : ''),
                $transfer->effective_date, actor: $actor, details: ['transfer_id' => $transfer->id, 'changed' => $labels]);
            if ($designationChanged) {
                $this->timeline->record($employee, 'designation_changed', 'Designation changed to '.($employee->designation()->value('name') ?? 'none'), $transfer->effective_date, actor: $actor, details: ['transfer_id' => $transfer->id]);
            }
            $this->audit->record('hr.employee.transferred', $employee, null, ['changed' => $labels, 'effective_date' => $transfer->effective_date->toDateString()], $actor ?? ($transfer->created_by ? User::query()->find($transfer->created_by) : null), $employee->label());

            return true;
        });
    }
}
