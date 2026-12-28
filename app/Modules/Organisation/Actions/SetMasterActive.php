<?php

namespace App\Modules\Organisation\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Activate or deactivate any Organisation master. Records are never deleted (history and
 * references must survive); deactivation is refused while active records still depend on it.
 */
class SetMasterActive
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, OrgModel $record, bool $active): OrgModel
    {
        Gate::forUser($actor)->authorize('deactivate', $record);

        return DB::transaction(function () use ($actor, $record, $active) {
            $record = $record::query()->lockForUpdate()->findOrFail($record->getKey());
            if ($record->is_active === $active) {
                return $record;
            }

            if (! $active && ($blockers = $record->deactivationBlockers()) !== []) {
                throw new DomainException(implode(' ', $blockers).' Deactivate or move them first.');
            }
            if ($active && $record->getAttribute('parent_id')) {
                $parent = $record::query()->find($record->parent_id);
                if ($parent && ! $parent->is_active) {
                    throw new DomainException('Activate the parent ('.$parent->label().') first.');
                }
            }

            $record->is_active = $active;
            $record->save();

            $noun = Str::snake(class_basename($record));
            $this->audit->record(
                $record->auditPrefix().$noun.($active ? '.activated' : '.deactivated'),
                $record, ['is_active' => ! $active], ['is_active' => $active], $actor, $record->label(),
            );

            return $record;
        });
    }
}
