<?php

namespace Tests\Feature\Organisation;

use App\Models\User;
use App\Modules\Core\Actions\Users\CreateUser;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Organisation\Actions\SetUserAccessScope;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\UserAccessScope;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Closing the two scope gaps found in review: unrestricted clones, and NULL-division data. */
class ScopeInheritanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOrganisation();
    }

    private function div(string $code): int
    {
        return BusinessDivision::where('code', $code)->value('id');
    }

    private function dept(string $code): int
    {
        return Department::where('code', $code)->value('id');
    }

    private function scoped(?array $divisions, ?array $departments, array $perms): User
    {
        $user = $this->userWithPermissions(...$perms);
        UserAccessScope::create(['user_id' => $user->id, 'division_mode' => $divisions === null ? 'all' : 'restricted', 'department_mode' => $departments === null ? 'all' : 'restricted']);
        foreach ($divisions ?? [] as $id) {
            DB::table('user_divisions')->insert(['user_id' => $user->id, 'division_id' => $id]);
        }
        foreach ($departments ?? [] as $id) {
            DB::table('user_departments')->insert(['user_id' => $user->id, 'department_id' => $id]);
        }
        app(AccessScope::class)->forget();

        return $user;
    }

    private function create(User $actor, string $username): User
    {
        return app(CreateUser::class)->execute($actor, ['name' => ucfirst($username), 'username' => $username, 'password' => 'Valid-Passw0rd'], []);
    }

    public function test_business_data_without_a_division_cannot_bypass_a_division_restriction(): void
    {
        $user = $this->scoped([$this->div('KNIT')], null, ['org.departments.view']);
        $scope = app(AccessScope::class);

        // Departments stand in for any future table with a nullable division_id (stock, sales, payroll ...).
        $visible = $scope->restrictDivisions(Department::query(), $user)->pluck('code')->all();
        $this->assertNotContains('HR', $visible, 'a row with no division is hidden by default');
        $this->assertNotContains('GARMENT', $visible);
        $this->assertContains('KNITTING', $visible);
        $this->assertFalse($scope->allowsDivision($user, null));

        // Only Organisation structure may opt in to "no division = company-wide".
        $this->assertTrue($scope->allowsStructure($user, null));
        $this->assertContains('HR', $scope->restrictMaster(Department::query(), $user)->pluck('code')->all());

        // Unrestricted users are unaffected.
        $this->assertSame(Department::count(), $scope->restrictDivisions(Department::query(), User::factory()->create())->count());
    }

    public function test_a_restricted_administrator_cannot_create_an_unrestricted_user(): void
    {
        $admin = $this->scoped([$this->div('KNIT')], [$this->dept('KNITTING')], ['core.users.create']);
        $new = $this->create($admin, 'new.person');

        $scope = app(AccessScope::class);
        $this->assertSame([$this->div('KNIT')], $scope->divisionIds($new));
        $this->assertSame([$this->dept('KNITTING')], $scope->departmentIds($new));
        $this->assertTrue(AuditLog::where('event', 'org.access_scope.changed')->where('entity_id', (string) $new->id)->exists());

        // ...and a restricted manager cannot then widen it.
        $manager = $this->scoped([$this->div('KNIT')], [$this->dept('KNITTING')], ['org.access-scopes.manage']);
        $this->expectException(AuthorizationException::class);
        app(SetUserAccessScope::class)->execute($manager, $new, ['division_mode' => 'all', 'department_mode' => 'all']);
    }

    public function test_unrestricted_creators_create_unrestricted_users_and_partial_scopes_copy_exactly(): void
    {
        $free = $this->userWithPermissions('core.users.create');
        $a = $this->create($free, 'a.person');
        $this->assertNull(UserAccessScope::where('user_id', $a->id)->first());

        $half = $this->scoped([$this->div('GARMENT')], null, ['core.users.create']);   // divisions restricted, departments free
        $b = $this->create($half, 'b.person');
        $this->assertSame([$this->div('GARMENT')], app(AccessScope::class)->divisionIds($b));
        $this->assertNull(app(AccessScope::class)->departmentIds($b));
    }

    public function test_a_failed_user_creation_leaves_no_scope_behind(): void
    {
        $admin = $this->scoped([$this->div('KNIT')], null, ['core.users.create']);
        $before = UserAccessScope::count();

        try {
            app(CreateUser::class)->execute($admin, ['name' => 'X', 'username' => 'a@b', 'password' => 'weak'], []);
        } catch (ValidationException) {
        }

        $this->assertSame($before, UserAccessScope::count());
    }
}
