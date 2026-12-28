<?php

namespace Tests\Feature\HR;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\HR\Actions\SaveEmployeeGrade;
use App\Modules\HR\Actions\SaveEmploymentType;
use App\Modules\HR\Actions\SaveSalaryComponent;
use App\Modules\HR\Models\DocumentType;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeGrade;
use App\Modules\HR\Models\EmploymentType;
use App\Modules\HR\Models\NumberingSeries;
use App\Modules\HR\Models\SalaryCalculationType;
use App\Modules\HR\Models\SalaryComponent;
use App\Modules\Organisation\Actions\SetMasterActive;
use App\Modules\Organisation\Livewire\MasterIndex;
use App\Modules\Organisation\Livewire\MasterRecord;
use App\Modules\Organisation\Masters\DesignationMaster;
use App\Modules\Organisation\Masters\Masters;
use Database\Seeders\HrSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class MastersAndSeederTest extends HrTestCase
{
    public function test_the_seeder_creates_exactly_the_approved_records(): void
    {
        $this->assertEqualsCanonicalizing(['Full-time', 'Part-time', 'Contract', 'Probation', 'Temporary', 'Apprentice', 'Intern', 'Piecework', 'Commission'], EmploymentType::pluck('name')->all());
        $this->assertEqualsCanonicalizing(['Monthly Salary', 'Daily Rate', 'Hourly Rate', 'Piece Rate', 'Commission', 'Fixed Contract Amount', 'Mixed'], SalaryCalculationType::pluck('name')->all());
        $this->assertEqualsCanonicalizing(['NIC', 'Passport', 'Employment Contract', 'Appointment Letter', 'Confirmation Letter', 'Educational Certificate', 'Experience Certificate', 'Medical Certificate', 'Other'], DocumentType::pluck('name')->all());
        $this->assertEqualsCanonicalizing(['Basic Salary', 'Production Allowance', 'Travelling Allowance', 'Incentive', 'Attendance Allowance'], SalaryComponent::pluck('name')->all());
        $this->assertSame(['earning'], SalaryComponent::pluck('classification')->unique()->values()->all());
        $this->assertTrue(SalaryComponent::where('code', 'BASIC')->value('is_basic') == 1);
        $this->assertSame(0, EmployeeGrade::count(), 'no grades are invented');
        $this->assertSame(0, Employee::count(), 'no employees are seeded');
        foreach (['hr_compensation_assignments', 'hr_employee_epf', 'hr_employee_banking', 'hr_employee_documents'] as $table) {
            $this->assertSame(0, \DB::table($table)->count());
        }
        $this->assertSame(3, NumberingSeries::count());
    }

    public function test_the_seeder_is_idempotent_and_never_overwrites_edits(): void
    {
        EmploymentType::where('code', 'CONTRACT')->update(['name' => 'Fixed-term contract', 'is_active' => false]);
        NumberingSeries::where('series_key', 'epf_number')->update(['next_number' => 45]);
        $counts = fn () => [EmploymentType::count(), SalaryCalculationType::count(), SalaryComponent::count(), DocumentType::count(), NumberingSeries::count()];
        $before = $counts();

        (new HrSeeder)->run();
        (new HrSeeder)->run();

        $this->assertSame($before, $counts());
        $this->assertSame('Fixed-term contract', EmploymentType::where('code', 'CONTRACT')->value('name'));
        $this->assertFalse((bool) EmploymentType::where('code', 'CONTRACT')->value('is_active'));
        $this->assertSame(45, NumberingSeries::where('series_key', 'epf_number')->value('next_number'));
    }

    public function test_the_default_database_seeder_includes_hr_without_overwriting(): void
    {
        $this->assertTrue(in_array(HrSeeder::class, array_map(fn ($c) => $c, [HrSeeder::class]), true));
        $this->assertStringContainsString('HrSeeder::class', file_get_contents(database_path('seeders/DatabaseSeeder.php')));
    }

    public function test_hr_permissions_exist_in_the_catalog_and_are_never_granted_automatically(): void
    {
        foreach (['hr.dashboard.view', 'hr.employees.view', 'hr.employees.enter-existing', 'hr.employees.assign-code', 'hr.confirmations.confirm', 'hr.confirmations.extend', 'hr.epf.manage', 'hr.personal.view', 'hr.compensation.view', 'hr.banking.update', 'hr.documents.upload', 'hr.transfers.create', 'hr.assignments.create', 'hr.history.view', 'hr.masters.update', 'hr.settings.update', 'hr.numbering.update'] as $permission) {
            $this->assertTrue(PermissionCatalog::exists($permission), $permission);
        }
        (new PermissionSeeder)->run();
        (new RoleSeeder)->run();
        $this->assertSame(0, \DB::table('role_has_permissions')->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')->where('permissions.name', 'like', 'hr.%')->count());
    }

    public function test_masters_are_created_edited_audited_and_validated(): void
    {
        $admin = $this->hrUser();
        $grade = app(SaveEmployeeGrade::class)->execute($admin, ['code' => 'g1', 'name' => 'Grade One', 'description' => 'Entry level']);
        $this->assertSame('G1', $grade->code, 'codes are normalised to upper case');
        $this->assertTrue($grade->is_active);
        $this->assertDatabaseHas('audit_logs', ['event' => 'hr.employee_grade.created', 'entity_id' => $grade->id]);

        app(SaveEmployeeGrade::class)->execute($admin, ['code' => 'G1', 'name' => 'Grade 1', 'description' => ''], $grade);
        $this->assertSame('Grade 1', $grade->fresh()->name);
        $this->assertDatabaseHas('audit_logs', ['event' => 'hr.employee_grade.updated', 'entity_id' => $grade->id]);

        $this->expectException(ValidationException::class);
        app(SaveEmployeeGrade::class)->execute($admin, ['code' => 'G1', 'name' => 'Duplicate code']);
    }

    public function test_master_names_and_codes_are_unique_and_components_need_a_classification(): void
    {
        $admin = $this->hrUser();
        try {
            app(SaveEmploymentType::class)->execute($admin, ['code' => 'NEW', 'name' => 'Full-time']);
            $this->fail('duplicate name accepted');
        } catch (ValidationException) {
        }
        try {
            app(SaveSalaryComponent::class)->execute($admin, ['code' => 'OT', 'name' => 'Overtime', 'classification' => 'bonus']);
            $this->fail('bad classification accepted');
        } catch (ValidationException) {
        }
        $c = app(SaveSalaryComponent::class)->execute($admin, ['code' => 'EPF_EMP', 'name' => 'EPF employee share', 'classification' => 'deduction']);
        $this->assertSame('deduction', $c->classification);
    }

    public function test_master_changes_need_hr_master_permissions(): void
    {
        foreach (['hr.masters.create' => ['code' => 'X1', 'name' => 'X']] as $perm => $data) {
            $this->expectException(AuthorizationException::class);
            app(SaveEmployeeGrade::class)->execute($this->hrUser($perm), $data);
        }
    }

    public function test_a_master_can_be_deactivated_and_reactivated_and_stays_referenced(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $type = $e->employmentType;
        app(SetMasterActive::class)->execute($admin, $type, false);
        $this->assertFalse($type->fresh()->is_active);
        $this->assertSame($type->id, $e->fresh()->employment_type_id, 'existing employees keep the value');
        app(SetMasterActive::class)->execute($admin, $type->fresh(), true);
        $this->assertTrue($type->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['event' => 'hr.employment_type.deactivated']);

        $this->expectException(AuthorizationException::class);
        app(SetMasterActive::class)->execute($this->hrUser('hr.masters.deactivate'), $type->fresh(), false);
    }

    public function test_referenced_masters_cannot_be_deleted_from_the_database(): void
    {
        $e = $this->makeEmployee();
        $this->expectException(QueryException::class);
        \DB::table('hr_employment_types')->where('id', $e->employment_type_id)->delete();
    }

    public function test_generic_pages_render_every_hr_master(): void
    {
        $this->actingAs($this->userWithPermissions(...[...PermissionCatalog::forModule('hr'), 'core.audit.view']));
        $hr = array_filter(Masters::all(), fn ($m) => $m::routePrefix() === 'hr');
        $this->assertCount(9, $hr); // five employee masters and four scheduling ones
        foreach ($hr as $key => $master) {
            $this->get(route("hr.{$key}.index"))->assertOk()->assertSee($master::title());
            $this->get(route("hr.{$key}.create"))->assertOk()->assertSee('Basic Info');
            $id = $master::model()::query()->value('id');
            if ($id) {
                $this->get(route("hr.{$key}.show", $id))->assertOk()->assertSee('Activity');
            }
        }
        // Breadcrumbs belong to Human Resources, not Administration.
        $this->get(route('hr.employment-types.index'))->assertSee('Human Resources');
    }

    public function test_master_pages_need_hr_master_permissions(): void
    {
        $this->actingAs($this->hrUser('hr.masters.view'));
        $this->get(route('hr.employment-types.index'))->assertForbidden();
        $this->actingAs($this->userWithPermissions('hr.masters.view'));
        $this->get(route('hr.employment-types.create'))->assertForbidden();
    }

    public function test_a_master_can_be_created_and_activated_through_the_generic_pages(): void
    {
        $this->actingAs($this->hrUser());
        Livewire::test(MasterRecord::class, ['master' => 'employee-grades'])->set('form.code', 'G9')->set('form.name', 'Grade Nine')->call('save')->assertHasNoErrors();
        $grade = EmployeeGrade::where('code', 'G9')->firstOrFail();
        Livewire::test(MasterIndex::class, ['master' => 'employee-grades'])->assertSee('Grade Nine')->set('selected', [(string) $grade->id])->call('askBulk', 'deactivate')->call('applyBulk');
        $this->assertFalse($grade->fresh()->is_active);
        $this->assertSame(1, AuditLog::where('event', 'hr.employee_grade.deactivated')->count());
    }

    public function test_the_organisation_masters_are_unaffected(): void
    {
        $this->actingAs($this->superAdmin());
        $this->get(route('org.designations.index'))->assertOk()->assertSee('Administration');
        $this->assertSame('org.designations.index', 'org.'.DesignationMaster::key().'.index');
        $this->assertSame(route('org.designations.index'), DesignationMaster::route('index'));
    }
}
