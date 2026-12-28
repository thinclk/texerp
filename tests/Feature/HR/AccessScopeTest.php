<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\Core\Actions\Users\CreateUser;
use App\Modules\Core\Actions\Users\SyncUserRoles;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\HR\Actions\ChangeEmploymentStatus;
use App\Modules\HR\Actions\DeactivateEmployeeUser;
use App\Modules\HR\Actions\LinkEmployeeUser;
use App\Modules\HR\Actions\SaveEpfRegistration;
use App\Modules\HR\Actions\UpdateEmployee;
use App\Modules\HR\Livewire\Employees\Index;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\HrDashboard;
use App\Modules\Organisation\Actions\SetUserAccessScope;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\UserAccessScope;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

class AccessScopeTest extends HrTestCase
{
    private function knitAndGarment(): array
    {
        $admin = $this->hrUser();
        $garmentDept = Department::where('division_id', $this->division('GARMENT')->id)->firstOrFail();
        $knit = $this->makeEmployee($admin, ['first_name' => 'Knitter']);
        $garment = $this->makeEmployee($admin, ['first_name' => 'Garmenter', 'division_id' => $this->division('GARMENT')->id, 'department_id' => $garmentDept->id]);

        return [$admin, $knit, $garment];
    }

    public function test_employee_queries_are_limited_to_the_division_scope(): void
    {
        [, $knit, $garment] = $this->knitAndGarment();
        $knitOnly = $this->restrictToDivisions($this->hrUser(), 'KNIT');

        $this->assertSame([$knit->id], Employee::query()->visibleTo($knitOnly)->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$knit->id, $garment->id], Employee::query()->visibleTo($this->hrUser())->pluck('id')->all());
        $this->assertSame(0, Employee::query()->visibleTo($this->restrictToDivisions($this->hrUser()))->count(), 'a restricted scope with no divisions sees nothing');
    }

    public function test_department_restriction_applies_in_the_query_too(): void
    {
        [, $knit] = $this->knitAndGarment();
        $user = $this->hrUser();
        UserAccessScope::create(['user_id' => $user->id, 'division_mode' => 'all', 'department_mode' => 'restricted']);
        \DB::table('user_departments')->insert(['user_id' => $user->id, 'department_id' => $this->department('HR')->id]);
        app(AccessScope::class)->forget($user);
        $this->assertSame(0, Employee::query()->visibleTo($user)->count());
        $this->assertFalse(app(EmployeeAccess::class)->inScope($user, $knit));
    }

    public function test_pages_and_actions_refuse_out_of_scope_employees(): void
    {
        [, $knit, $garment] = $this->knitAndGarment();
        $knitOnly = $this->restrictToDivisions($this->hrUser(), 'KNIT');

        $this->actingAs($knitOnly);
        $this->get(route('hr.employees.show', $knit))->assertOk();
        $this->get(route('hr.employees.show', $garment))->assertForbidden();
        $this->get(route('hr.employees.index'))->assertOk()->assertSee('Knitter')->assertDontSee('Garmenter');

        $this->expectException(AuthorizationException::class);
        app(UpdateEmployee::class)->execute($knitOnly, $garment, ['first_name' => 'Hacked']);
    }

    public function test_reporting_managers_outside_the_scope_cannot_be_chosen(): void
    {
        [, , $garment] = $this->knitAndGarment();
        $knitOnly = $this->restrictToDivisions($this->hrUser(), 'KNIT');
        $this->expectException(ValidationException::class);
        $this->makeEmployee($knitOnly, ['first_name' => 'New', 'reporting_manager_id' => $garment->id]);
    }

    public function test_dashboard_figures_follow_the_viewers_scope_and_permissions(): void
    {
        [$admin, $knit] = $this->knitAndGarment();
        SaveEpfRegistration::class;
        app(SaveEpfRegistration::class)->execute($admin, $knit, ['status' => 'registered', 'membership_number' => '001']);
        $dash = app(HrDashboard::class);
        $figure = fn (array $stats, string $label) => collect($stats)->firstWhere('label', $label)['value'] ?? null;

        $all = $dash->stats($admin);
        $this->assertSame(2, $figure($all, 'Total employees'));
        $this->assertSame(1, $figure($all, 'EPF-registered employees'));
        $this->assertSame(0, $figure($all, 'Non-registered employees'), 'only EXPLICITLY confirmed non-registration counts');
        $this->assertSame(1, $figure($all, 'EPF status not recorded'));
        $this->assertSame(2, $figure($all, 'Temporary employees'));

        $knitOnly = $this->restrictToDivisions($this->hrUser(), 'KNIT');
        $scoped = $dash->stats($knitOnly);
        $this->assertSame(1, $figure($scoped, 'Total employees'));
        $this->assertNull($figure($scoped, 'Garment employees'), 'a division outside the scope is not even listed');
        $this->assertSame(1, $figure($scoped, 'Socks (Knit) employees'));

        $noEpf = $dash->stats($this->hrUser('hr.epf.view', 'hr.confirmations.view'));
        $this->assertNull($figure($noEpf, 'EPF-registered employees'));
        $this->assertNull($figure($noEpf, 'Overdue for confirmation'));
        $this->assertSame([], $dash->stats($this->userWithPermissions('hr.dashboard.view')), 'no employee permission = no figures');

        $breakdown = $dash->departmentBreakdown($knitOnly);
        $this->assertSame(['Knitting'], array_column($breakdown['rows'], 'department'));
    }

    public function test_a_restricted_administrator_cannot_create_an_unrestricted_account_or_widen_scope(): void
    {
        $this->seedOrganisation();
        $restricted = $this->userWithPermissions('core.users.create', 'core.users.view', 'core.users.assign-roles', 'org.access-scopes.manage', 'core.users.update');
        $this->restrictToDivisions($restricted, 'KNIT');

        $new = app(CreateUser::class)->execute($restricted, ['name' => 'New Person', 'username' => 'newperson', 'password' => 'Str0ng!Passw0rd#x']);
        $this->assertSame([$this->division('KNIT')->id], app(AccessScope::class)->divisionIds($new), 'the new account inherits the creator’s restriction');

        try {
            app(SetUserAccessScope::class)->execute($restricted, $new, ['division_mode' => 'all', 'department_mode' => 'all']);
            $this->fail('widened to unrestricted');
        } catch (AuthorizationException) {
        }
        try {
            app(SetUserAccessScope::class)->execute($restricted, $new, ['division_mode' => 'restricted', 'division_ids' => [$this->division('GARMENT')->id], 'department_mode' => 'all']);
            $this->fail('granted a division outside own scope');
        } catch (AuthorizationException) {
        }

        // Cannot hand out a role holding permissions the actor lacks (e.g. the HR permissions).
        $powerful = Role::create(['name' => 'HR power', 'guard_name' => 'web']);
        $powerful->givePermissionTo(Permission::findOrCreate('hr.compensation.view', 'web'));
        $this->expectException(AuthorizationException::class);
        app(SyncUserRoles::class)->execute($restricted, $new, [$powerful->id]);
    }

    public function test_the_global_activity_log_hides_hr_events_from_people_who_cannot_see_every_employee(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin, ['first_name' => 'Confidential']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'hr.employee.created']);

        // audit viewer without any HR permission
        $this->actingAs($this->userWithPermissions('core.audit.view'));
        Livewire::test(\App\Modules\Core\Livewire\Audit\Index::class)->assertDontSee('Confidential')->assertDontSee('hr.employee.created');

        // HR + audit, but restricted to one division: still hidden
        $this->actingAs($this->restrictToDivisions($this->userWithPermissions(...[...PermissionCatalog::forModule('hr'), 'core.audit.view']), 'KNIT'));
        Livewire::test(\App\Modules\Core\Livewire\Audit\Index::class)->assertDontSee('Confidential');

        // HR + audit with full scope: visible
        $this->actingAs($this->userWithPermissions(...[...PermissionCatalog::forModule('hr'), 'core.audit.view']));
        Livewire::test(\App\Modules\Core\Livewire\Audit\Index::class)->assertSee('Confidential');
    }

    public function test_linking_a_user_is_optional_one_to_one_and_grants_nothing(): void
    {
        $admin = $this->hrUser();
        $a = $this->makeEmployee($admin);
        $b = $this->makeEmployee($admin, ['first_name' => 'Other']);
        $user = User::factory()->create();

        app(LinkEmployeeUser::class)->execute($admin, $a, $user->id);
        $this->assertSame($user->id, $a->fresh()->user_id);
        $this->assertSame(0, $user->fresh()->getAllPermissions()->count(), 'linking grants no permissions');
        $this->assertTrue($user->fresh()->isActive());

        try {
            app(LinkEmployeeUser::class)->execute($admin, $b, $user->id); // user already linked
            $this->fail('one user linked to two employees');
        } catch (DomainException) {
        }
        try {
            \DB::table('hr_employees')->where('id', $b->id)->update(['user_id' => $user->id]); // and the database agrees
            $this->fail('unique index missing');
        } catch (UniqueConstraintViolationException) {
        }

        app(LinkEmployeeUser::class)->execute($admin, $a, null);
        $this->assertNull($a->fresh()->user_id);
        app(LinkEmployeeUser::class)->execute($admin, $b, $user->id);
        $this->assertSame($user->id, $b->fresh()->user_id);
    }

    public function test_linking_needs_the_permission_and_the_right_to_see_the_user(): void
    {
        $a = $this->makeEmployee();
        $user = User::factory()->create();
        try {
            app(LinkEmployeeUser::class)->execute($this->hrUser('hr.employees.link-user'), $a, $user->id);
            $this->fail('allowed without link permission');
        } catch (AuthorizationException) {
        }
        $noUsers = $this->userWithPermissions('hr.employees.link-user', 'hr.employees.view');
        $this->expectException(AuthorizationException::class);
        app(LinkEmployeeUser::class)->execute($noUsers, $a, $user->id);
    }

    public function test_employee_status_and_account_status_are_independent_and_deactivation_is_explicit(): void
    {
        $admin = $this->userWithPermissions(...[...PermissionCatalog::forModule('hr'), 'core.users.view', 'core.users.deactivate']);
        $e = $this->makeEmployee($admin);
        $user = User::factory()->create();
        app(LinkEmployeeUser::class)->execute($admin, $e, $user->id);

        app(ChangeEmploymentStatus::class)->execute($admin, $e, ['status' => 'resigned', 'resignation_date' => '2026-11-01', 'last_working_date' => '2026-11-30', 'reason' => 'Relocating']);
        $e->refresh();
        $this->assertSame('resigned', $e->status->value);
        $this->assertSame('2026-11-30', $e->last_working_date->toDateString());
        $this->assertTrue($user->fresh()->isActive(), 'ending employment does not touch the login');
        $this->assertNull($e->deleted_at, 'the record is retained');

        app(DeactivateEmployeeUser::class)->execute($admin, $e);
        $this->assertSame(UserStatus::Inactive, $user->fresh()->status);
    }

    public function test_deactivating_a_user_needs_both_permissions_and_a_departed_employee(): void
    {
        $admin = $this->userWithPermissions(...[...PermissionCatalog::forModule('hr'), 'core.users.view', 'core.users.deactivate']);
        $e = $this->makeEmployee($admin);
        $user = User::factory()->create();
        app(LinkEmployeeUser::class)->execute($admin, $e, $user->id);

        try {
            app(DeactivateEmployeeUser::class)->execute($admin, $e); // still active
            $this->fail('deactivated the account of an active employee');
        } catch (DomainException) {
        }
        app(ChangeEmploymentStatus::class)->execute($admin, $e, ['status' => 'terminated']);
        try {
            app(DeactivateEmployeeUser::class)->execute($this->hrUser(), $e->fresh()); // no core.users.deactivate
            $this->fail('allowed without the user permission');
        } catch (AuthorizationException) {
        }
        $this->assertTrue($user->fresh()->isActive());
    }

    public function test_status_change_needs_permission_and_returning_to_work_clears_departure_details(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        try {
            app(ChangeEmploymentStatus::class)->execute($this->hrUser('hr.employees.manage-status'), $e, ['status' => 'inactive']);
            $this->fail('allowed');
        } catch (AuthorizationException) {
        }
        app(ChangeEmploymentStatus::class)->execute($admin, $e, ['status' => 'resigned', 'last_working_date' => '2026-05-01']);
        app(ChangeEmploymentStatus::class)->execute($admin, $e, ['status' => 'active']);
        $this->assertNull($e->fresh()->last_working_date);
        $this->assertTrue($e->events()->where('event_type', 'status_changed')->count() === 2);
    }

    public function test_the_employee_list_bulk_status_action_goes_through_the_action_and_respects_scope(): void
    {
        [$admin, $knit, $garment] = $this->knitAndGarment();
        $knitOnly = $this->restrictToDivisions($this->hrUser(), 'KNIT');
        $this->actingAs($knitOnly);
        Livewire::test(Index::class)->set('selected', [(string) $knit->id, (string) $garment->id])->call('askBulk', 'inactive')->call('applyBulk');
        $this->assertSame('inactive', $knit->fresh()->status->value);
        $this->assertSame('active', $garment->fresh()->status->value, 'out-of-scope rows are never touched');
    }
}
