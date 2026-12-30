<?php

namespace App\Modules\Leave\Services;

use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveTransaction;

/** Balance = the sum of the ledger. Submitted requests are shown as pending, not yet consumed. */
class LeaveBalances
{
    public function __construct(private readonly LeaveSettings $settings) {}

    public function balance(int $employeeId, int $typeId, int $year): float
    {
        return round((float) LeaveTransaction::query()->where(['employee_id' => $employeeId, 'leave_type_id' => $typeId, 'leave_year' => $year])->sum('days'), 2);
    }

    public function pending(int $employeeId, int $typeId, int $year, ?int $exceptRequest = null): float
    {
        [$from, $to] = $this->settings->bounds($year);

        return round((float) LeaveRequest::query()->where(['employee_id' => $employeeId, 'leave_type_id' => $typeId, 'status' => 'submitted'])
            ->when($exceptRequest, fn ($q) => $q->where('id', '!=', $exceptRequest))
            ->whereDate('from_date', '>=', $from)->whereDate('from_date', '<=', $to)->sum('days'), 2);
    }
}
