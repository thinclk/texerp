<?php

namespace App\Modules\Organisation\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Common behaviour of the Organisation masters. */
abstract class OrgModel extends Model
{
    /** What to call this record in the audit log and in pick lists. */
    public function label(): string
    {
        return (string) ($this->getAttribute('name') ?? $this->getKey());
    }

    /** Values written to the audit log (relations by readable name, never raw secrets). @return array<string, mixed> */
    abstract public function auditValues(): array;

    /** Reasons this record cannot be deactivated right now. @return list<string> */
    public function deactivationBlockers(): array
    {
        return [];
    }

    /** Audit-event prefix of this master's events. */
    public function auditPrefix(): string
    {
        return 'org.';
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($query->getModel()->getTable().'.is_active', true);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
