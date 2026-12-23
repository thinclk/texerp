<?php

namespace App\Modules\Organisation\Services;

use App\Models\User;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\CostCentre;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\OperationalSection;
use App\Modules\Organisation\Models\OrgModel;
use App\Modules\Organisation\Models\UserAccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Organisation access scopes: which business divisions and departments a user may see.
 *
 *  - "all"        => unrestricted for that dimension (also the default when the user has no scope row)
 *  - "restricted" => ONLY the explicitly assigned records; an empty list means NOTHING (never "everything")
 *  - Both dimensions are enforced together (AND) wherever a record has both.
 *  - Super Administrators are always unrestricted.
 *  - Records with no division (company-wide structure, shared departments) are not hidden by a division restriction.
 *
 * Future HR, Inventory, Manufacturing and Accounting modules call restrictDivisions() /
 * restrictDepartments() / allows*() for queries, permission checks, dashboards and exports.
 */
class AccessScope
{
    /** @var array<int, array{divisions: ?list<int>, departments: ?list<int>}> */
    private array $memo = [];

    /** @return ?list<int> null = unrestricted; [] = restricted to nothing */
    public function divisionIds(User $user): ?array
    {
        return $this->resolve($user)['divisions'];
    }

    /** @return ?list<int> */
    public function departmentIds(User $user): ?array
    {
        return $this->resolve($user)['departments'];
    }

    public function isUnrestricted(User $user): bool
    {
        return $this->divisionIds($user) === null && $this->departmentIds($user) === null;
    }

    public function allowsDivision(User $user, ?int $divisionId): bool
    {
        $ids = $this->divisionIds($user);

        // A record with NO division is not covered by a division restriction: it is hidden, never waved through.
        return $ids === null || ($divisionId !== null && in_array($divisionId, $ids, true));
    }

    /**
     * For Organisation STRUCTURE only (company-wide groups, shared departments): a record with no
     * division is visible to everyone who may see the master. Business data (stock, sales, payroll,
     * ...) must use allowsDivision() so a missing division can never bypass a restriction.
     */
    public function allowsStructure(User $user, ?int $divisionId): bool
    {
        return $divisionId === null || $this->allowsDivision($user, $divisionId);
    }

    public function allowsDepartment(User $user, int $departmentId): bool
    {
        $ids = $this->departmentIds($user);

        return $ids === null || in_array($departmentId, $ids, true);
    }

    /** Division restriction on any query that has a division column. Rows with a NULL division are EXCLUDED unless $includeNull is set (Organisation structure only). */
    public function restrictDivisions(Builder $query, User $user, string $column = 'division_id', bool $includeNull = false): Builder
    {
        $ids = $this->divisionIds($user);
        if ($ids === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($ids, $column, $includeNull) {
            $q->whereIn($column, $ids);
            if ($includeNull) {
                $q->orWhereNull($column);
            }
        });
    }

    /** Department restriction on any query that has a department column. */
    public function restrictDepartments(Builder $query, User $user, string $column = 'department_id'): Builder
    {
        $ids = $this->departmentIds($user);

        return $ids === null ? $query : $query->whereIn($column, $ids);
    }

    /** Whether one Organisation record is inside the user's scope. */
    public function allowsRecord(User $user, OrgModel $record): bool
    {
        return match (true) {
            $record instanceof BusinessDivision => $this->allowsDivision($user, $record->exists ? $record->id : null),
            $record instanceof OperationalSection => $this->allowsDivision($user, $record->division_id),
            $record instanceof CostCentre => $this->allowsStructure($user, $record->division_id),
            $record instanceof Department => $this->allowsStructure($user, $record->division_id)
                && ($record->exists ? $this->allowsDepartment($user, $record->id) : true),
            default => true,
        };
    }

    /** Apply the scope to a master's list query. */
    public function restrictMaster(Builder $query, User $user): Builder
    {
        $model = $query->getModel();

        return match (true) {
            $model instanceof BusinessDivision => ($ids = $this->divisionIds($user)) === null ? $query : $query->whereIn('id', $ids),
            $model instanceof OperationalSection => $this->restrictDivisions($query, $user),
            $model instanceof CostCentre => $this->restrictDivisions($query, $user, includeNull: true),
            $model instanceof Department => $this->restrictDepartments($this->restrictDivisions($query, $user, includeNull: true), $user, 'id'),
            default => $query,
        };
    }

    public function forget(?User $user = null): void
    {
        $user ? $this->memo = array_diff_key($this->memo, [$user->getKey() => 1]) : $this->memo = [];
    }

    /** @return array{divisions: ?list<int>, departments: ?list<int>} */
    private function resolve(User $user): array
    {
        return $this->memo[$user->getKey()] ??= $this->load($user);
    }

    private function load(User $user): array
    {
        if ($user->isSuperAdmin()) {
            return ['divisions' => null, 'departments' => null];
        }

        $scope = UserAccessScope::query()->where('user_id', $user->getKey())->first();
        if (! $scope) {
            return ['divisions' => null, 'departments' => null];
        }

        $pick = fn (string $mode, string $table, string $column) => $mode === UserAccessScope::ALL
            ? null
            : DB::table($table)->where('user_id', $user->getKey())->pluck($column)->map(fn ($v) => (int) $v)->all();

        return [
            'divisions' => $pick($scope->division_mode, 'user_divisions', 'division_id'),
            'departments' => $pick($scope->department_mode, 'user_departments', 'department_id'),
        ];
    }
}
