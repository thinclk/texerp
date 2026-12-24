<?php

namespace App\Modules\HR\Actions;

use App\Modules\HR\Models\EmployeeTransfer;
use App\Modules\HR\Services\TransferApplier;

/** The scheduled job: applies every pending transfer whose effective date has arrived. Safe to run any number of times. */
class ApplyDueTransfers
{
    public function __construct(private readonly TransferApplier $applier) {}

    /** @return int number of transfers applied in this run */
    public function execute(): int
    {
        $applied = 0;
        EmployeeTransfer::query()->where('status', EmployeeTransfer::PENDING)->whereDate('effective_date', '<=', today())
            ->orderBy('effective_date')->orderBy('id')->pluck('id')
            ->each(function (int $id) use (&$applied) {
                $this->applier->apply($id) && $applied++;
            });

        return $applied;
    }
}
