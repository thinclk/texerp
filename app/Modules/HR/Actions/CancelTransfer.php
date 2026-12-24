<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\EmployeeTransfer;
use App\Modules\HR\Services\EmployeeAccess;
use Illuminate\Support\Facades\DB;

class CancelTransfer
{
    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access) {}

    public function execute(User $actor, EmployeeTransfer $transfer): EmployeeTransfer
    {
        $this->access->ensure($actor, 'hr.transfers.cancel', $transfer->employee);

        return DB::transaction(function () use ($actor, $transfer) {
            $transfer = EmployeeTransfer::query()->lockForUpdate()->findOrFail($transfer->id);
            if ($transfer->status !== EmployeeTransfer::PENDING) {
                throw new DomainException('Only a pending transfer can be cancelled. An applied transfer is history; record a new transfer to move the employee again.');
            }
            $transfer->forceFill(['status' => EmployeeTransfer::CANCELLED])->save();
            $this->audit->record('hr.transfer.cancelled', $transfer->employee, null, ['effective_date' => $transfer->effective_date->toDateString()], $actor, $transfer->employee->label());

            return $transfer;
        });
    }
}
