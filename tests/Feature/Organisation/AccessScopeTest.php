<?php

namespace Tests\Feature\Organisation;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Organisation\Actions\SaveDepartment;
use App\Modules\Organisation\Actions\SetUserAccessScope;
use App\Modules\Organisation\Livewire\MasterIndex;
use App\Modules\Organisation\Livewire\UserAccessPanel;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\CostCentre;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\OperationalSection;
use App\Modules\Organisation\Models\UserAccessScope;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AccessScopeTest extends TestCase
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

    private function scoped(?array $divisions = null, ?array $departments = null, array $extra = []): User
    {
        $user = $this->userWithPermissions('org.divisions.view', 'org.departments.view', 'org.sections.view', 'org.cost-centres.view', ...$extra);
        $this->force($user, $divisions, $departments);

        return $user;
    }

    /** Writes a scope directly (bypassing the action) so enforcement can be tested in isolation. */
    private function force(User $user, ?array $divisions, ?array $departments): void
    {
        UserAccessScope::updateOrCreate(['user_id' => $user->id], [
            'division_mode' => $divisions === null ? 'all' : 'restricted', 'department_mode' => $departments === null ? 'all' : 'restricted',
        ]);
        DB::table('user_divisions')->where('user_id', $user->id)->delete();
        DB::table('user_departments')->where('user_id', $user->id)->delete();
        foreach ($divisions ?? [] as $id) {
            DB::table('user_divisions')->insert(['user_id' => $user->id, 'division_id' => $id]);
        }
        foreach ($departments ?? [] as $id) {
            DB::table('user_departments')->insert(['user_id' => $user->id, 'department_id' => $id]);
        }
        app(AccessScope::class)->forget();
    }

    // ---- the mechanism ---------------------------------------------------------------------------

    public function test_a_user_without_a_scope_row_is_unrestricted(): void
    {
        $user = User::factory()->create();
        $scope = app(AccessScope::class);

        $this->assertNull($scope->divisionIds($user));
        $this->assertNull($scope->departmentIds($user));
        $this->assertTrue($scope->isUnrestricted($user));
        $this->assertTrue($scope->allowsDivision($user, $this->div('KNIT')));
    }

    public function test_restricted_with_nothing_assigned_grants_nothing_and_never_everything(): void
    {
        $user = $this->scoped([], []);
        $scope = app(AccessScope::class);

        $this->assertSame([], $scope->divisionIds($user));
        $this->assertSame([], $scope->departmentIds($user));
        $this->assertFalse($scope->allowsDivision($user, $this->div('KNIT')));
        $this->assertFalse($scope->allowsDepartment($user, $this->dept('HR')));
        $this->assertSame(0, $scope->restrictMaster(BusinessDivision::query(), $user)->count());
        $this->assertSame(0, $scope->restrictMaster(Department::query(), $user)->count());
        // A record with NO division never slips through a division restriction...
        $this->assertFalse($scope->allowsDivision($user, null));
        // ...only Organisation structure (company-wide groups, shared departments) is visible without one.
        $this->assertTrue($scope->allowsStructure($user, null));
    }

    public function test_divisions_and_departments_are_both_enforced(): void
    {
        $user = $this->scoped([$this->div('KNIT')], [$this->dept('KNITTING'), $this->dept('GARMENT'), $this->dept('HR')]);
        $visible = app(AccessScope::class)->restrictMaster(Department::query(), $user)->pluck('code')->sort()->values()->all();

        // KNITTING: in both lists. GARMENT: in the department list but its division is not allowed. HR: shared (no division) and listed.
        $this->assertSame(['HR', 'KNITTING'], $visible);
    }

    public function test_masters_are_filtered_by_the_applicable_restriction(): void
    {
        $user = $this->scoped([$this->div('KNIT')], null);
        $scope = app(AccessScope::class);

        $this->assertSame(['KNIT'], $scope->restrictMaster(BusinessDivision::query(), $user)->pluck('code')->all());
        $this->assertEqualsCanonicalizing(['KNIT-MR', 'KNIT-PACK', 'KNIT-LINK'], $scope->restrictMaster(OperationalSection::query(), $user)->pluck('code')->all());
        $this->assertContains('BPL-MAIN', $scope->restrictMaster(CostCentre::query(), $user)->pluck('code')->all(), 'company-wide group stays visible');
        $this->assertNotContains('BPL-GARMENT-PROD', $scope->restrictMaster(CostCentre::query(), $user)->pluck('code')->all());
        $this->assertSame(Department::count() - 1, $scope->restrictMaster(Department::query(), $user)->count(), 'only GARMENT is hidden');
    }

    public function test_super_administrators_are_always_unrestricted(): void
    {
        $admin = $this->superAdmin();
        $this->force($admin, [], []);

        $this->assertNull(app(AccessScope::class)->divisionIds($admin));
        $this->assertSame(Department::count(), app(AccessScope::class)->restrictMaster(Department::query(), $admin)->count());
    }

    // ---- through the application -----------------------------------------------------------------

    public function test_lists_and_records_respect_the_scope(): void
    {
        $user = $this->scoped([$this->div('KNIT')], null);
        $this->actingAs($user);

        Livewire::test(MasterIndex::class, ['master' => 'departments'])->assertSee('Knitting')->assertDontSee('Garment');

        $garment = Department::where('code', 'GARMENT')->first();
        $knit = Department::where('code', 'KNITTING')->first();
        $this->get(route('org.departments.show', $garment->id))->assertForbidden();
        $this->get(route('org.departments.show', $knit->id))->assertOk();

        $this->assertFalse($user->can('view', $garment));
        $this->assertTrue($user->can('view', $knit));
        $this->assertFalse($user->can('update', $knit), 'viewing in scope does not grant update');
    }

    public function test_a_scoped_administrator_cannot_create_or_move_records_outside_their_scope(): void
    {
        $user = $this->scoped([$this->div('KNIT')], null, ['org.departments.create', 'org.departments.update']);
        $garment = $this->div('GARMENT');

        try {
            app(SaveDepartment::class)->execute($user, ['code' => 'G2', 'name' => 'G2', 'division_id' => $garment]);
            $this->fail('created outside scope');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('division_id', $e->errors());
        }
        $this->assertDatabaseMissing('departments', ['code' => 'G2']);

        $knitting = app(SaveDepartment::class)->execute($user, ['code' => 'K2', 'name' => 'K2', 'division_id' => $this->div('KNIT')]);
        $this->assertSame('K2', $knitting->code);
    }

    public function test_workspace_visibility_follows_permission_not_scope_and_scope_page_is_protected(): void
    {
        $manager = $this->userWithPermissions('org.access-scopes.manage');
        $html = $this->actingAs($manager)->get(route('core.workspaces.show', 'administration'))->assertOk()->assertSee('User Access')->assertDontSee('Departments')->getContent();
        $this->assertStringContainsString('Access Management', $html);
        $this->get(route('org.access.index'))->assertOk();

        $this->actingAs(User::factory()->create())->get(route('org.access.index'))->assertForbidden();
        $this->actingAs($this->userWithPermissions('org.departments.view'))->get(route('org.access.index'))->assertForbidden();
        $this->actingAs($this->userWithPermissions('org.departments.view'))->get(route('core.workspaces.show', 'administration'))
            ->assertSee('Organisation')->assertSee('Departments')->assertDontSee('User Access')->assertDontSee('Cost Centres');
    }

    // ---- assigning scopes -------------------------------------------------------------------------

    private function manager(array $extra = []): User
    {
        return $this->userWithPermissions('org.access-scopes.manage', ...$extra);
    }

    private function input(array $o = []): array
    {
        return $o + ['division_mode' => 'restricted', 'division_ids' => [], 'department_mode' => 'all', 'department_ids' => []];
    }

    public function test_an_administrator_can_assign_and_remove_restrictions_and_it_is_audited(): void
    {
        $manager = $this->manager();
        $target = User::factory()->create();

        app(SetUserAccessScope::class)->execute($manager, $target, $this->input(['division_ids' => [$this->div('KNIT'), (string) $this->div('GARMENT')], 'department_mode' => 'restricted', 'department_ids' => [$this->dept('HR')]]));
        $this->assertEqualsCanonicalizing([$this->div('KNIT'), $this->div('GARMENT')], app(AccessScope::class)->divisionIds($target));
        $this->assertSame([$this->dept('HR')], app(AccessScope::class)->departmentIds($target));
        $this->assertSame(2, DB::table('user_divisions')->where('user_id', $target->id)->count());

        $log = AuditLog::where('event', 'org.access_scope.changed')->latest('id')->firstOrFail();
        $this->assertSame('All divisions', $log->old_values['divisions']);
        $this->assertSame($manager->id, $log->user_id);

        app(SetUserAccessScope::class)->execute($manager, $target, ['division_mode' => 'all', 'department_mode' => 'all']);
        $this->assertNull(app(AccessScope::class)->divisionIds($target));
        $this->assertSame(0, DB::table('user_divisions')->where('user_id', $target->id)->count(), 'switching to "all" leaves no stale assignments');
    }

    public function test_restricted_with_an_empty_list_is_stored_as_restricted_not_as_all(): void
    {
        app(SetUserAccessScope::class)->execute($this->manager(), $target = User::factory()->create(), $this->input());

        $this->assertSame('restricted', UserAccessScope::where('user_id', $target->id)->value('division_mode'));
        $this->assertSame([], app(AccessScope::class)->divisionIds($target));
    }

    public function test_scope_input_is_validated_against_real_records(): void
    {
        $other = Company::create(['code' => 'OTH', 'name' => 'Other', 'currency_code' => 'LKR', 'timezone' => 'Asia/Colombo', 'fy_start_month' => 4, 'fy_start_day' => 1, 'is_active' => false]);
        $foreign = BusinessDivision::create(['company_id' => $other->id, 'code' => 'F', 'name' => 'F', 'classification' => 'manufacturing', 'is_active' => true]);

        foreach ([$this->input(['division_ids' => [99999]]), $this->input(['division_ids' => [$foreign->id]]), $this->input(['division_mode' => 'some']), $this->input(['division_ids' => ['KNIT']])] as $bad) {
            try {
                app(SetUserAccessScope::class)->execute($this->manager(), User::factory()->create(), $bad);
                $this->fail('accepted '.json_encode($bad));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_nobody_can_change_their_own_scope(): void
    {
        $manager = $this->manager();
        $this->expectException(AuthorizationException::class);
        app(SetUserAccessScope::class)->execute($manager, $manager, ['division_mode' => 'all', 'department_mode' => 'all']);
    }

    public function test_the_permission_is_required(): void
    {
        $this->expectException(AuthorizationException::class);
        app(SetUserAccessScope::class)->execute($this->userWithPermissions('org.divisions.view'), User::factory()->create(), $this->input());
    }

    public function test_a_restricted_administrator_cannot_grant_beyond_their_own_scope(): void
    {
        $admin = $this->manager();
        $this->force($admin, [$this->div('KNIT')], [$this->dept('KNITTING'), $this->dept('HR')]);
        $target = User::factory()->create();
        $set = fn (array $i) => app(SetUserAccessScope::class)->execute($admin, $target, $i);

        foreach ([
            ['division_mode' => 'all', 'department_mode' => 'restricted', 'department_ids' => [$this->dept('HR')]],                                  // unrestricted divisions
            ['division_mode' => 'restricted', 'division_ids' => [$this->div('GARMENT')], 'department_mode' => 'restricted', 'department_ids' => []], // a division they lack
            ['division_mode' => 'restricted', 'division_ids' => [$this->div('KNIT')], 'department_mode' => 'all'],                                   // unrestricted departments
            ['division_mode' => 'restricted', 'division_ids' => [$this->div('KNIT')], 'department_mode' => 'restricted', 'department_ids' => [$this->dept('SALES')]],
        ] as $escalation) {
            try {
                $set($escalation);
                $this->fail('escalation accepted: '.json_encode($escalation));
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertNull(UserAccessScope::where('user_id', $target->id)->first());

        $set(['division_mode' => 'restricted', 'division_ids' => [$this->div('KNIT')], 'department_mode' => 'restricted', 'department_ids' => [$this->dept('HR')]]);
        $this->assertSame([$this->div('KNIT')], app(AccessScope::class)->divisionIds($target), 'a subset of their own scope is fine');
    }

    public function test_super_administrators_cannot_be_scoped_and_only_a_super_administrator_manages_them(): void
    {
        $super = $this->superAdmin();
        try {
            app(SetUserAccessScope::class)->execute($this->manager(), $super, $this->input());
            $this->fail('a normal manager must not manage a super administrator');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(DomainException::class);
        app(SetUserAccessScope::class)->execute($this->superAdmin(), $super, $this->input());
    }

    // ---- the user page integration -----------------------------------------------------------------

    public function test_the_user_page_offers_the_tab_only_to_those_who_may_manage_scopes(): void
    {
        $target = User::factory()->create();
        $viewer = $this->userWithPermissions('core.users.view');
        $manager = $this->manager(['core.users.view']);

        $this->actingAs($viewer)->get(route('core.users.show', $target))->assertOk()->assertDontSee('Organisation Access');
        $this->actingAs($manager)->get(route('core.users.show', $target))->assertOk()->assertSee('Organisation Access');
        $this->get(route('core.users.show', ['user' => $target, 'tab' => 'access']))->assertOk()->assertSee('Business divisions');
    }

    public function test_the_access_panel_saves_through_the_action(): void
    {
        $manager = $this->manager();
        $target = User::factory()->create();
        $this->actingAs($manager);

        Livewire::test(UserAccessPanel::class, ['userId' => $target->id])
            ->set('divisionMode', 'restricted')->set('divisionIds', [(string) $this->div('KNIT')])->call('save');

        $this->assertSame([$this->div('KNIT')], app(AccessScope::class)->divisionIds($target));

        $this->actingAs(User::factory()->create());
        Livewire::test(UserAccessPanel::class, ['userId' => $target->id])->assertForbidden();
    }
}
