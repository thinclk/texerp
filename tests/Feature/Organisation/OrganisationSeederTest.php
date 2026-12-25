<?php

namespace Tests\Feature\Organisation;

use App\Models\User;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\CostCentre;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\Designation;
use App\Modules\Organisation\Models\FinancialYear;
use App\Modules\Organisation\Models\Location;
use App\Modules\Organisation\Models\OperationalSection;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RoleSeeder;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OrganisationSeederTest extends TestCase
{
    public function test_it_seeds_the_confirmed_company_location_and_divisions(): void
    {
        $this->seedOrganisation();

        $company = Company::sole();
        $this->assertSame('Bluetex Private Limited', $company->name);
        $this->assertSame('BPL', $company->code);
        $this->assertSame(['Sri Lanka', 'LKR', 'Asia/Colombo', 4, 1], [$company->country, $company->currency_code, $company->timezone, $company->fy_start_month, $company->fy_start_day]);
        // Unknown details are left blank, never invented.
        $this->assertNull($company->registration_number);
        $this->assertNull($company->tax_references);
        $this->assertNull($company->phone);
        $this->assertNull($company->email);
        $this->assertNull($company->website);

        $main = Location::sole();
        $this->assertSame(['MAIN', 'Main Factory'], [$main->code, $main->name]);

        $this->assertSame(
            ['GARMENT' => 'manufacturing', 'KNIT' => 'manufacturing', 'SHARED' => 'shared'],
            BusinessDivision::query()->orderBy('code')->pluck('classification', 'code')->all(),
        );
        $this->assertSame('Socks (Knit)', BusinessDivision::where('code', 'KNIT')->value('name'));
    }

    public function test_it_seeds_the_section_department_cost_centre_and_designation_structures(): void
    {
        $this->seedOrganisation();

        $linking = OperationalSection::where('code', 'KNIT-LINK')->first();
        $this->assertSame('KNIT-PACK', $linking->parent->code);
        $this->assertSame('KNIT', $linking->division->code);
        $this->assertSame(5, OperationalSection::count());
        $this->assertTrue(OperationalSection::query()->pluck('location_id')->unique()->count() === 1);
        $this->assertSame('SHARED', OperationalSection::where('code', 'ADMIN')->first()->division->code);

        $this->assertSame(17, Department::count());
        $this->assertSame('PACKING', Department::where('code', 'LINKING')->first()->parent->code);
        $this->assertSame('PROD', Department::where('code', 'GARMENT')->first()->parent->code);
        $this->assertNull(Department::where('code', 'ACCOUNTS')->first()->division_id);   // shared functional department
        $this->assertSame('KNIT', Department::where('code', 'KNITTING')->first()->division->code);

        $this->assertSame(16, Designation::count());
        $this->assertTrue(Designation::where('name', 'Linking Operator')->exists());

        $root = CostCentre::where('name', 'Main - BPL')->first();
        $this->assertTrue($root->is_group);
        $this->assertSame(5, $root->children()->count());
        $this->assertSame('GARMENT', CostCentre::where('name', 'Garment Production')->first()->division->code);
        $this->assertSame('SHARED', CostCentre::where('name', 'Shared Factory Operations')->first()->division->code);

        $year = FinancialYear::sole();
        $this->assertSame(['2026/2027', '2026-04-01', '2027-03-31', true, false], [$year->name, $year->start_date->toDateString(), $year->end_date->toDateString(), $year->is_current, $year->is_closed]);
    }

    public function test_running_it_again_changes_nothing_and_preserves_administrator_edits(): void
    {
        $this->seedOrganisation();
        $company = Company::sole();
        $company->update(['name' => 'Bluetex (Pvt) Ltd', 'phone' => '011 000 0000']);
        Department::where('code', 'HR')->update(['name' => 'People & Culture', 'is_active' => false]);
        $custom = Department::create(['company_id' => $company->id, 'code' => 'CUSTOM', 'name' => 'Custom', 'is_active' => true]);
        $counts = fn () => [Company::count(), Location::count(), BusinessDivision::count(), OperationalSection::count(), Department::count(), Designation::count(), CostCentre::count(), FinancialYear::count()];
        $before = $counts();

        $this->seedOrganisation();
        $this->seedOrganisation();

        $this->assertSame($before, $counts());
        $this->assertSame('Bluetex (Pvt) Ltd', Company::sole()->name);
        $this->assertSame('011 000 0000', Company::sole()->phone);
        $hr = Department::where('code', 'HR')->first();
        $this->assertSame('People & Culture', $hr->name);
        $this->assertFalse($hr->is_active, 'a deactivated record is not silently reactivated');
        $this->assertTrue(Department::whereKey($custom->id)->exists(), 'custom records are never deleted');
    }

    public function test_it_creates_no_people_or_transactions_and_no_users(): void
    {
        $this->seedOrganisation();

        $this->assertSame(0, User::count());
        $this->assertSame([], array_values(array_filter(\Schema::getTableListing(), fn ($t) => preg_match('/^(hr|inv|sel|pur|mfg|acc|pay)_/', $t))), 'no employee, stock, sales or accounting tables exist or were filled');
    }

    /** The default seed also creates the first administrator, which needs credentials: synthetic, test-only, never real. */
    private function useSyntheticAdminCredentials(): void
    {
        config([
            'tex.admin.name' => 'Test Administrator', 'tex.admin.username' => 'seeder-test-admin', 'tex.admin.email' => null,
            'tex.admin.password' => 'Synthetic!Seeder#2026', 'tex.admin.must_change_password' => true,
        ]);
    }

    public function test_permissions_are_added_without_touching_existing_roles(): void
    {
        $this->useSyntheticAdminCredentials();
        $custom = Role::create(['name' => 'Customised', 'guard_name' => 'web']);
        $custom->givePermissionTo(Permission::findOrCreate('core.users.view', 'web'));
        $admin = Role::create(['name' => 'Administrator', 'guard_name' => 'web']); // already exists, as on a live system
        $admin->givePermissionTo('core.users.view');

        $this->seed(DatabaseSeeder::class);
        (new RoleSeeder)->run();

        foreach (PermissionCatalog::forModule('org') as $name) {
            $this->assertDatabaseHas('permissions', ['name' => $name, 'guard_name' => 'web']);
        }
        $this->assertSame(['core.users.view'], $custom->refresh()->permissions->pluck('name')->all());
        $this->assertSame(['core.users.view'], $admin->refresh()->permissions->pluck('name')->all(), 'an existing role is never silently broadened');
        $this->assertTrue(PermissionCatalog::exists('org.departments.view'));
        $this->assertTrue(PermissionCatalog::exists('org.access-scopes.manage'));
    }

    public function test_the_default_seed_includes_the_organisation_and_is_repeatable(): void
    {
        $this->useSyntheticAdminCredentials();
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, Company::count());
        $this->assertSame(17, Department::count());
    }
}
