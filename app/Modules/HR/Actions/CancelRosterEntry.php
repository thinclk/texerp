<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\RosterEntry;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\RosterCollisions;
use Illuminate\Support\Facades\DB;

/** Removes a future override so the default schedule applies again. The entry is kept as "cancelled". */
class CancelRosterEntry
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EmployeeAccess $access,
        private readonly RosterCollisions $collisions,
    ) {}

    public function execute(User $actor, RosterEntry $entry): void
    {
        $employee = $entry->employee;
        $this->access->ensure($actor, 'hr.roster.cancel', $employee);

        DB::transaction(function () use ($actor, $entry, $employee) {
            $entry = RosterEntry::query()->lockForUpdate()->findOrFail($entry->id);
            if ($entry->status !== 'active' || $entry->date->isBefore(today())) {
                throw new DomainException('Only a current or future entry can be cancelled.');
            }
            $entry->update(['status' => 'cancelled', 'active_date' => null, 'closed_by' => $actor->id, 'closed_at' => now()]);
            $this->collisions->ensure($employee, $entry->date->toDateString());
            $this->audit->record('hr.roster.cancelled', $employee, ['date' => $entry->date->toDateString(), 'kind' => $entry->kind], null, $actor, $employee->label());
        });
    }
}
