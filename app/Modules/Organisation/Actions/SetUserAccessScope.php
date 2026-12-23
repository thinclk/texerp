<?php

namespace App\Modules\Organisation\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\UserAccessScope;
use App\Modules\Organisation\Services\AccessScope;
use App\Modules\Organisation\Services\CompanySettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Sets which business divisions / departments a user may access.
 *
 *  - mode "all" = unrestricted; mode "restricted" = exactly the listed records (an empty list = nothing).
 *  - Nobody can change their own scope.
 *  - An administrator can only hand out what their own scope covers: a restricted administrator may
 *    neither grant "all" nor any record outside their own list (narrowing someone is always allowed).
 *  - Super Administrators are always unrestricted and cannot be scoped.
 */
class SetUserAccessScope
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AccessScope $scope,
        private readonly CompanySettings $settings,
    ) {}

    /**
     * @param  array{division_mode: string, division_ids?: array<int|string>, department_mode: string, department_ids?: array<int|string>}  $input
     */
    public function execute(User $actor, User $target, array $input): User
    {
        Gate::forUser($actor)->authorize('manage', [UserAccessScope::class, $target]);

        if ($target->isSuperAdmin()) {
            throw new DomainException('Super Administrators are always unrestricted and cannot be scoped.');
        }
        $company = $this->settings->requireCurrent();

        $data = Validator::make($input, [
            'division_mode' => ['required', Rule::in([UserAccessScope::ALL, UserAccessScope::RESTRICTED])],
            'department_mode' => ['required', Rule::in([UserAccessScope::ALL, UserAccessScope::RESTRICTED])],
            'division_ids' => ['nullable', 'array'],
            'division_ids.*' => ['integer', Rule::exists('business_divisions', 'id')->where('company_id', $company->id)],
            'department_ids' => ['nullable', 'array'],
            'department_ids.*' => ['integer', Rule::exists('departments', 'id')->where('company_id', $company->id)],
        ])->validate();

        $divisionIds = $data['division_mode'] === UserAccessScope::ALL ? [] : array_values(array_unique(array_map('intval', $data['division_ids'] ?? [])));
        $departmentIds = $data['department_mode'] === UserAccessScope::ALL ? [] : array_values(array_unique(array_map('intval', $data['department_ids'] ?? [])));

        $this->guardEscalation($actor, $target, $data['division_mode'], $divisionIds, $data['department_mode'], $departmentIds);

        return DB::transaction(function () use ($actor, $target, $data, $divisionIds, $departmentIds) {
            $before = $this->snapshot($target);

            UserAccessScope::query()->updateOrCreate(
                ['user_id' => $target->id],
                ['division_mode' => $data['division_mode'], 'department_mode' => $data['department_mode']],
            );
            DB::table('user_divisions')->where('user_id', $target->id)->delete();
            DB::table('user_departments')->where('user_id', $target->id)->delete();
            DB::table('user_divisions')->insert(array_map(fn ($id) => ['user_id' => $target->id, 'division_id' => $id], $divisionIds));
            DB::table('user_departments')->insert(array_map(fn ($id) => ['user_id' => $target->id, 'department_id' => $id], $departmentIds));
            $this->scope->forget($target);

            $after = $this->snapshot($target);
            if ($before !== $after) {
                [$old, $new] = $this->audit->diff($before, $after);
                $this->audit->record('org.access_scope.changed', $target, $old, $new, $actor, $target->username);
            }

            return $target;
        });
    }

    /** @param  list<int>  $divisionIds @param  list<int>  $departmentIds */
    private function guardEscalation(User $actor, User $target, string $divisionMode, array $divisionIds, string $departmentMode, array $departmentIds): void
    {
        $myDivisions = $this->scope->divisionIds($actor);
        $myDepartments = $this->scope->departmentIds($actor);

        // Granting "all" (unrestricted) needs to be unrestricted yourself.
        if (($divisionMode === UserAccessScope::ALL && $myDivisions !== null) || ($departmentMode === UserAccessScope::ALL && $myDepartments !== null)) {
            throw new AuthorizationException('You cannot grant unrestricted access beyond your own scope.');
        }
        if ($myDivisions !== null && array_diff($divisionIds, $myDivisions) !== []) {
            throw new AuthorizationException('You can only assign business divisions within your own access scope.');
        }
        if ($myDepartments !== null && array_diff($departmentIds, $myDepartments) !== []) {
            throw new AuthorizationException('You can only assign departments within your own access scope.');
        }

    }

    /** @return array<string, mixed> */
    private function snapshot(User $user): array
    {
        $scope = UserAccessScope::query()->where('user_id', $user->id)->first();
        $names = fn (string $pivot, string $col, string $model) => $model::query()->whereIn('id', DB::table($pivot)->where('user_id', $user->id)->pluck($col))->orderBy('name')->pluck('name')->all();

        return [
            'divisions' => ($scope?->division_mode ?? 'all') === 'all' ? 'All divisions' : $names('user_divisions', 'division_id', BusinessDivision::class),
            'departments' => ($scope?->department_mode ?? 'all') === 'all' ? 'All departments' : $names('user_departments', 'department_id', Department::class),
        ];
    }
}
