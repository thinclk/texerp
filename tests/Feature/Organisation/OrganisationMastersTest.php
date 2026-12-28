<?php

namespace Tests\Feature\Organisation;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Organisation\Actions\SaveBusinessDivision;
use App\Modules\Organisation\Actions\SaveCostCentre;
use App\Modules\Organisation\Actions\SaveDepartment;
use App\Modules\Organisation\Actions\SaveDesignation;
use App\Modules\Organisation\Actions\SaveLocation;
use App\Modules\Organisation\Actions\SaveOperationalSection;
use App\Modules\Organisation\Actions\SetMasterActive;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\CostCentre;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\Designation;
use App\Modules\Organisation\Models\Location;
use App\Modules\Organisation\Models\OperationalSection;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrganisationMastersTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOrganisation();
        $this->admin = $this->userWithPermissions(
            'org.locations.create', 'org.locations.update', 'org.locations.deactivate',
            'org.divisions.create', 'org.divisions.update', 'org.divisions.deactivate',
            'org.sections.create', 'org.sections.update', 'org.sections.deactivate',
            'org.departments.create', 'org.departments.update', 'org.departments.deactivate',
            'org.designations.create', 'org.designations.update', 'org.designations.deactivate',
            'org.cost-centres.create', 'org.cost-centres.update', 'org.cost-centres.deactivate',
        );
    }

    private function dept(string $code): Department
    {
        return Department::where('code', $code)->firstOrFail();
    }

    private function errors(callable $fn): array
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Expected a validation failure.');
    }

    // ---- creation, updates, audit -------------------------------------------------------------

    public function test_masters_can_be_created_updated_and_are_audited(): void
    {
        $location = app(SaveLocation::class)->execute($this->admin, ['code' => 'ofc1', 'name' => 'Head Office', 'type' => 'office']);
        $this->assertSame('OFC1', $location->code, 'codes are upper-cased');
        $this->assertTrue($location->is_active);
        $this->assertSame(Company::sole()->id, $location->company_id);

        app(SaveLocation::class)->execute($this->admin, ['code' => 'OFC1', 'name' => 'Head Office (Colombo)', 'type' => 'office'], $location);

        $created = AuditLog::where('event', 'org.location.created')->firstOrFail();
        $updated = AuditLog::where('event', 'org.location.updated')->firstOrFail();
        $this->assertSame($this->admin->id, $created->user_id);
        $this->assertSame('Head Office', $updated->old_values['name']);
        $this->assertSame('Head Office (Colombo)', $updated->new_values['name']);
    }

    public function test_a_save_that_changes_nothing_writes_no_audit_entry(): void
    {
        $d = $this->dept('SALES');
        app(SaveDepartment::class)->execute($this->admin, ['code' => 'SALES', 'name' => $d->name, 'parent_id' => $d->parent_id, 'division_id' => null], $d);

        $this->assertSame(0, AuditLog::where('event', 'org.department.updated')->count());
    }

    public function test_hierarchy_changes_are_audited_by_readable_names(): void
    {
        $dept = $this->dept('MARKETING');
        app(SaveDepartment::class)->execute($this->admin, ['code' => 'MARKETING', 'name' => 'Marketing', 'parent_id' => $this->dept('OPS')->id], $dept);

        $log = AuditLog::where('event', 'org.department.updated')->firstOrFail();
        $this->assertSame('Sales & Marketing', $log->old_values['parent']);
        $this->assertSame('Operations', $log->new_values['parent']);
    }

    // ---- uniqueness -----------------------------------------------------------------------------

    public function test_codes_are_unique_within_their_scope(): void
    {
        $this->assertArrayHasKey('code', $this->errors(fn () => app(SaveBusinessDivision::class)->execute($this->admin, ['code' => 'knit', 'name' => 'Other', 'classification' => 'manufacturing'])));
        $this->assertArrayHasKey('code', $this->errors(fn () => app(SaveDepartment::class)->execute($this->admin, ['code' => 'HR', 'name' => 'Another HR'])));
        $this->assertArrayHasKey('code', $this->errors(fn () => app(SaveCostCentre::class)->execute($this->admin, ['code' => 'BPL-MAIN', 'name' => 'x', 'is_group' => false])));
        $this->assertArrayHasKey('name', $this->errors(fn () => app(SaveDesignation::class)->execute($this->admin, ['code' => 'NEW', 'name' => 'Packer'])));

        // The same record may keep its own code on update.
        $d = $this->dept('HR');
        app(SaveDepartment::class)->execute($this->admin, ['code' => 'HR', 'name' => 'Human Resources', 'parent_id' => $d->parent_id], $d);
        $this->addToAssertionCount(1);
    }

    public function test_database_enforces_unique_codes_even_if_the_application_is_bypassed(): void
    {
        $this->expectException(QueryException::class);
        Department::create(['company_id' => Company::sole()->id, 'code' => 'HR', 'name' => 'Dup', 'is_active' => true]);
    }

    public function test_input_is_validated_by_the_action_itself(): void
    {
        $this->assertArrayHasKey('code', $this->errors(fn () => app(SaveLocation::class)->execute($this->admin, ['code' => 'bad code!', 'name' => 'x', 'type' => 'factory'])));
        $this->assertArrayHasKey('type', $this->errors(fn () => app(SaveLocation::class)->execute($this->admin, ['code' => 'OK', 'name' => 'x', 'type' => 'castle'])));
        $this->assertArrayHasKey('classification', $this->errors(fn () => app(SaveBusinessDivision::class)->execute($this->admin, ['code' => 'NEWDIV', 'name' => 'x', 'classification' => 'weird'])));
        $this->assertArrayHasKey('email', $this->errors(fn () => app(SaveLocation::class)->execute($this->admin, ['code' => 'OK', 'name' => 'x', 'type' => 'factory', 'email' => 'nope'])));
    }

    // ---- hierarchy ------------------------------------------------------------------------------

    public function test_a_department_cannot_become_its_own_ancestor(): void
    {
        $prod = $this->dept('PROD');
        foreach (['PROD', 'KNITTING', 'LINKING'] as $loop) { // self, child and grandchild-of-grandchild
            $errors = $this->errors(fn () => app(SaveDepartment::class)->execute($this->admin, ['code' => 'PROD', 'name' => 'Production', 'parent_id' => $this->dept($loop)->id], $prod));
            $this->assertArrayHasKey('parent_id', $errors, "parent {$loop}");
        }
        $this->assertNull($prod->refresh()->parent_id);
    }

    public function test_sections_and_cost_centres_reject_cycles_too(): void
    {
        $pack = OperationalSection::where('code', 'KNIT-PACK')->first();
        $link = OperationalSection::where('code', 'KNIT-LINK')->first();
        $errors = $this->errors(fn () => app(SaveOperationalSection::class)->execute($this->admin, [
            'code' => 'KNIT-PACK', 'name' => $pack->name, 'location_id' => $pack->location_id, 'division_id' => $pack->division_id, 'parent_id' => $link->id,
        ], $pack));
        $this->assertArrayHasKey('parent_id', $errors);

        $root = CostCentre::where('code', 'BPL-MAIN')->first();
        $child = CostCentre::where('code', 'BPL-KNIT-PROD')->first();
        $child->update(['is_group' => true]);
        $errors = $this->errors(fn () => app(SaveCostCentre::class)->execute($this->admin, ['code' => 'BPL-MAIN', 'name' => $root->name, 'is_group' => true, 'parent_id' => $child->id], $root));
        $this->assertArrayHasKey('parent_id', $errors);
    }

    public function test_sections_must_match_their_parents_location_and_division(): void
    {
        $other = Location::create(['company_id' => Company::sole()->id, 'code' => 'BR1', 'name' => 'Branch', 'type' => 'branch', 'is_active' => true]);
        $pack = OperationalSection::where('code', 'KNIT-PACK')->first();
        $garment = BusinessDivision::where('code', 'GARMENT')->first();
        $make = fn (array $o) => fn () => app(SaveOperationalSection::class)->execute($this->admin, $o + ['code' => 'SUB1', 'name' => 'Sub', 'parent_id' => $pack->id, 'location_id' => $pack->location_id, 'division_id' => $pack->division_id]);

        $this->assertArrayHasKey('location_id', $this->errors($make(['location_id' => $other->id])));
        $this->assertArrayHasKey('division_id', $this->errors($make(['division_id' => $garment->id])));

        $ok = $make([])();
        $this->assertSame($pack->id, $ok->parent_id);
    }

    public function test_children_inherit_the_parents_division_and_cannot_contradict_it(): void
    {
        $knitting = $this->dept('KNITTING');
        $garment = BusinessDivision::where('code', 'GARMENT')->first();

        $this->assertArrayHasKey('division_id', $this->errors(fn () => app(SaveDepartment::class)->execute($this->admin, ['code' => 'X1', 'name' => 'X', 'parent_id' => $knitting->id, 'division_id' => $garment->id])));

        $child = app(SaveDepartment::class)->execute($this->admin, ['code' => 'X2', 'name' => 'Inherits', 'parent_id' => $knitting->id]);
        $this->assertSame($knitting->division_id, $child->division_id);

        $shared = app(SaveDepartment::class)->execute($this->admin, ['code' => 'X3', 'name' => 'Under shared parent', 'parent_id' => $this->dept('OPS')->id, 'division_id' => $garment->id]);
        $this->assertSame($garment->id, $shared->division_id, 'a shared parent allows any division below it');
    }

    public function test_only_group_cost_centres_can_have_children_and_groups_with_children_stay_groups(): void
    {
        $posting = CostCentre::where('code', 'BPL-ADMIN')->first();
        $this->assertArrayHasKey('parent_id', $this->errors(fn () => app(SaveCostCentre::class)->execute($this->admin, ['code' => 'NEWCC', 'name' => 'x', 'is_group' => false, 'parent_id' => $posting->id])));

        $root = CostCentre::where('code', 'BPL-MAIN')->first();
        $this->assertArrayHasKey('is_group', $this->errors(fn () => app(SaveCostCentre::class)->execute($this->admin, ['code' => 'BPL-MAIN', 'name' => $root->name, 'is_group' => false], $root)));
    }

    public function test_relationships_must_stay_inside_the_company(): void
    {
        $otherCompany = Company::create(['code' => 'OTH', 'name' => 'Other Co', 'currency_code' => 'LKR', 'timezone' => 'Asia/Colombo', 'fy_start_month' => 4, 'fy_start_day' => 1, 'is_active' => false]);
        $foreignDivision = BusinessDivision::create(['company_id' => $otherCompany->id, 'code' => 'FD', 'name' => 'Foreign', 'classification' => 'manufacturing', 'is_active' => true]);
        $foreignDept = Department::create(['company_id' => $otherCompany->id, 'code' => 'FDEPT', 'name' => 'Foreign', 'is_active' => true]);

        $this->assertArrayHasKey('division_id', $this->errors(fn () => app(SaveDepartment::class)->execute($this->admin, ['code' => 'Y1', 'name' => 'y', 'division_id' => $foreignDivision->id])));
        $this->assertArrayHasKey('parent_id', $this->errors(fn () => app(SaveDepartment::class)->execute($this->admin, ['code' => 'Y2', 'name' => 'y', 'parent_id' => $foreignDept->id])));
        $this->assertArrayHasKey('division_id', $this->errors(fn () => app(SaveCostCentre::class)->execute($this->admin, ['code' => 'Y3', 'name' => 'y', 'is_group' => false, 'division_id' => $foreignDivision->id])));
        // ...and a record of another company cannot be edited through the current company.
        $this->expectException(ValidationException::class);
        app(SaveDepartment::class)->execute($this->admin, ['code' => 'FDEPT', 'name' => 'Hijack'], $foreignDept);
    }

    // ---- deactivation ---------------------------------------------------------------------------

    public function test_records_with_active_dependents_cannot_be_deactivated(): void
    {
        $action = app(SetMasterActive::class);

        foreach ([
            $this->dept('KNITTING'),                                         // active sub-departments
            OperationalSection::where('code', 'KNIT-PACK')->first(),         // active sub-section
            BusinessDivision::where('code', 'KNIT')->first(),                // sections, departments, cost centres
            Location::where('code', 'MAIN')->first(),                        // sections
            CostCentre::where('code', 'BPL-MAIN')->first(),                  // children
        ] as $record) {
            try {
                $action->execute($this->admin, $record, false);
                $this->fail(class_basename($record).' should be blocked');
            } catch (DomainException $e) {
                $this->assertTrue($record->refresh()->is_active);
            }
        }
    }

    public function test_leaves_deactivate_and_reactivate_and_parents_follow_afterwards(): void
    {
        $action = app(SetMasterActive::class);
        $linking = $this->dept('LINKING');

        $action->execute($this->admin, $linking, false);
        $this->assertFalse($linking->refresh()->is_active);
        $this->assertSame(1, AuditLog::where('event', 'org.department.deactivated')->count());

        $action->execute($this->admin, $this->dept('PACKING'), false);          // now a leaf
        try {
            $action->execute($this->admin, $linking, true);                      // parent is inactive
            $this->fail('child must not be activated under an inactive parent');
        } catch (DomainException) {
            $this->assertFalse($linking->refresh()->is_active);
        }
        $action->execute($this->admin, $this->dept('PACKING'), true);
        $action->execute($this->admin, $linking, true);
        $this->assertTrue($linking->refresh()->is_active);
    }

    public function test_inactive_records_are_kept_and_cannot_be_chosen_as_new_parents(): void
    {
        $action = app(SetMasterActive::class);
        $action->execute($this->admin, $this->dept('LINKING'), false);
        $action->execute($this->admin, $this->dept('PACKING'), false);

        $this->assertArrayHasKey('parent_id', $this->errors(fn () => app(SaveDepartment::class)->execute($this->admin, ['code' => 'Z1', 'name' => 'z', 'parent_id' => $this->dept('PACKING')->id])));
        $this->assertTrue(Department::whereKey($this->dept('PACKING')->id)->exists(), 'history is preserved: nothing is ever deleted');
    }

    public function test_database_refuses_to_delete_referenced_records(): void
    {
        $this->expectException(QueryException::class);
        BusinessDivision::where('code', 'KNIT')->delete();
    }

    // ---- permissions ----------------------------------------------------------------------------

    public function test_actions_enforce_permissions_without_the_ui(): void
    {
        $nobody = User::factory()->create();
        $viewer = $this->userWithPermissions('org.departments.view');

        foreach ([$nobody, $viewer] as $actor) {
            foreach ([
                fn () => app(SaveDepartment::class)->execute($actor, ['code' => 'NO', 'name' => 'no']),
                fn () => app(SaveDepartment::class)->execute($actor, ['code' => 'HR', 'name' => 'x'], $this->dept('HR')),
                fn () => app(SetMasterActive::class)->execute($actor, $this->dept('SALES'), false),
                fn () => app(SaveCostCentre::class)->execute($actor, ['code' => 'NO', 'name' => 'no', 'is_group' => false]),
            ] as $attempt) {
                try {
                    $attempt();
                    $this->fail('expected a denial');
                } catch (AuthorizationException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
        $this->assertDatabaseMissing('departments', ['code' => 'NO']);
    }

    public function test_each_ability_is_separate(): void
    {
        $creator = $this->userWithPermissions('org.designations.create');
        app(SaveDesignation::class)->execute($creator, ['code' => 'TAILOR', 'name' => 'Tailor']);

        $this->expectException(AuthorizationException::class); // create does not imply update
        app(SaveDesignation::class)->execute($creator, ['code' => 'TAILOR', 'name' => 'Tailor 2'], Designation::where('code', 'TAILOR')->first());
    }
}
