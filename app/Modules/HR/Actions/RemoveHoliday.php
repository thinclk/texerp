<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Holiday;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RemoveHoliday
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, Holiday $holiday): void
    {
        $list = $holiday->list;
        Gate::forUser($actor)->authorize('update', $list);
        if ($holiday->date->isBefore(today())) {
            throw new DomainException('A past holiday is part of the schedule history and cannot be removed.');
        }
        DB::transaction(function () use ($actor, $holiday, $list) {
            $this->audit->record('hr.holiday.removed', $list, ['date' => $holiday->date->toDateString(), 'description' => $holiday->description, 'type' => $holiday->type], null, $actor, $list->label());
            $holiday->delete();
        });
    }
}
