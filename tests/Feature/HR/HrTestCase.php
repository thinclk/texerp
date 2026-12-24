<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\HR\Actions\CreateEmployee;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmploymentType;
use App\Modules\HR\Services\HrSettings;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\UserAccessScope;
use App\Modules\Organisation\Services\AccessScope;
use App\Modules\Organisation\Services\CompanySettings;
use Database\Seeders\HrSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Shared set-up: seeded organisation + HR masters, and helpers to build users and employees. */
abstract class HrTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOrganisation();
        (new HrSeeder)->run();
        app(CompanySettings::class)->forget();
        app(HrSettings::class)->forget();
    }

    /** A non-super user holding every HR permission (and the right to see user accounts, needed to link one). */
    protected function hrUser(string ...$without): User
    {
        $all = array_values(array_diff(PermissionCatalog::forModule('hr'), $without));

        return $this->userWithPermissions(...$all, ...['core.users.view']);
    }

    protected function division(string $code): BusinessDivision
    {
        return BusinessDivision::query()->where('code', $code)->firstOrFail();
    }

    protected function department(string $code): Department
    {
        return Department::query()->where('code', $code)->firstOrFail();
    }

    protected function type(string $code = 'FULL_TIME'): EmploymentType
    {
        return EmploymentType::query()->where('code', $code)->firstOrFail();
    }

    /** Restrict a user to the given division codes (all departments). */
    protected function restrictToDivisions(User $user, string ...$codes): User
    {
        UserAccessScope::query()->updateOrCreate(['user_id' => $user->id], ['division_mode' => 'restricted', 'department_mode' => 'all']);
        DB::table('user_divisions')->where('user_id', $user->id)->delete();
        foreach ($codes as $code) {
            DB::table('user_divisions')->insert(['user_id' => $user->id, 'division_id' => $this->division($code)->id]);
        }
        app(AccessScope::class)->forget($user);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    /** @return array<string, mixed> input of a new knit hire */
    protected function payload(array $over = []): array
    {
        return $over + [
            'first_name' => 'Nimal', 'last_name' => 'Perera', 'date_of_joining' => '2026-01-15',
            'division_id' => $this->division('KNIT')->id, 'department_id' => $this->department('KNITTING')->id,
            'employment_type_id' => $this->type()->id,
        ];
    }

    protected function makeEmployee(?User $actor = null, array $over = []): Employee
    {
        return app(CreateEmployee::class)->execute($actor ?? $this->hrUser(), $this->payload($over));
    }
}
