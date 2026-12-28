<?php

namespace App\Modules\HR\Support;

use App\Models\User;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\DocumentType;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeGrade;
use App\Modules\HR\Models\EmploymentType;
use App\Modules\HR\Models\SalaryCalculationType;
use App\Modules\HR\Models\SalaryComponent;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\Designation;
use App\Modules\Organisation\Models\Location;
use App\Modules\Organisation\Models\OperationalSection;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Database\Eloquent\Builder;

/** Pick-list options for HR forms and filters. Organisation lists are limited to what the user's access scope allows. */
final class PickLists
{
    /** @return array<int, string> id => name; active records plus (always) the one currently selected */
    private static function options(Builder $query, ?int $include, string $label = 'name'): array
    {
        $query->where(function (Builder $q) use ($include) {
            $q->where('is_active', true);
            if ($include) {
                $q->orWhere('id', $include);
            }
        });

        return $query->orderBy($label)->pluck($label, 'id')->all();
    }

    private static function scope(): AccessScope
    {
        return app(AccessScope::class);
    }

    public static function divisions(User $user, ?int $include = null): array
    {
        return self::options(self::scope()->restrictMaster(BusinessDivision::query(), $user), $include);
    }

    public static function departments(User $user, ?int $divisionId = null, ?int $include = null): array
    {
        $query = self::scope()->restrictMaster(Department::query(), $user);
        if ($divisionId) {
            $query->where(fn ($q) => $q->whereNull('division_id')->orWhere('division_id', $divisionId));
        }

        return self::options($query, $include);
    }

    public static function sections(User $user, ?int $divisionId = null, ?int $locationId = null, ?int $include = null): array
    {
        $query = self::scope()->restrictMaster(OperationalSection::query(), $user);
        $divisionId && $query->where('division_id', $divisionId);
        $locationId && $query->where('location_id', $locationId);

        return self::options($query, $include);
    }

    public static function locations(?int $include = null): array
    {
        return self::options(Location::query(), $include);
    }

    public static function designations(?int $include = null): array
    {
        return self::options(Designation::query(), $include);
    }

    public static function grades(?int $include = null): array
    {
        return self::options(EmployeeGrade::query(), $include);
    }

    public static function employmentTypes(?int $include = null): array
    {
        return self::options(EmploymentType::query(), $include);
    }

    public static function salaryTypes(): array
    {
        return self::options(SalaryCalculationType::query(), null);
    }

    public static function documentTypes(): array
    {
        return self::options(DocumentType::query(), null);
    }

    /** Earning / deduction components that can be added as lines (the basic salary is the base amount, not a line). */
    public static function salaryComponents(): array
    {
        return SalaryComponent::query()->where('is_active', true)->where('is_basic', false)->orderBy('classification')->orderBy('name')
            ->get()->mapWithKeys(fn ($c) => [$c->id => $c->name.' ('.$c->classification.')'])->all();
    }

    /** Possible reporting managers: only employees the user may see. @return array<int, string> */
    public static function managers(User $user, ?int $exceptId = null): array
    {
        return Employee::query()->visibleTo($user)->when($exceptId, fn ($q) => $q->where('hr_employees.id', '!=', $exceptId))
            ->whereNotIn('status', [EmploymentStatus::Resigned->value, EmploymentStatus::Terminated->value, EmploymentStatus::Retired->value])
            ->orderBy('display_name')->limit(1000)->get(['id', 'display_name', 'employee_code'])
            ->mapWithKeys(fn ($e) => [$e->id => $e->display_name.' ('.$e->employee_code.')'])->all();
    }

    /** Users who could be linked to an employee: not yet linked. @return array<int, string> */
    public static function linkableUsers(?int $include = null): array
    {
        $linked = Employee::withTrashed()->whereNotNull('user_id')->pluck('user_id');

        return User::query()->where(fn ($q) => $q->whereNotIn('id', $linked)->when($include, fn ($q2) => $q2->orWhere('id', $include)))
            ->orderBy('name')->limit(500)->get(['id', 'name', 'username'])->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.$u->username.')'])->all();
    }
}
