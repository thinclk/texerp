<?php

namespace Tests\Feature\Organisation;

use App\Models\User;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Organisation\Actions\SaveDepartment;
use App\Modules\Organisation\Actions\SaveFinancialYear;
use App\Modules\Organisation\Livewire\MasterIndex;
use App\Modules\Organisation\Livewire\MasterRecord;
use App\Modules\Organisation\Masters\Masters;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\Designation;
use App\Modules\Organisation\Models\FinancialYear;
use Livewire\Livewire;
use Tests\TestCase;

class OrganisationUiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOrganisation();
    }

    private function all(): User
    {
        return $this->superAdmin();
    }

    public function test_every_master_has_working_list_create_and_record_pages(): void
    {
        $this->actingAs($this->all());

        foreach (array_filter(Masters::all(), fn ($m) => $m::routePrefix() === 'org') as $key => $master) {
            $this->get(route("org.{$key}.index"))->assertOk()->assertSee($master::title());
            $this->get(route("org.{$key}.create"))->assertOk()->assertSee('Basic Info')->assertSee('Save');
            $id = $master::model()::query()->value('id');
            $this->get(route("org.{$key}.show", $id))->assertOk()->assertSee('Basic Info')->assertSee('Activity');
        }
        $this->get(route('org.company.show'))->assertOk()->assertSee('Bluetex Private Limited');
        $this->get(route('org.access.index'))->assertOk();
    }

    public function test_pages_require_their_permissions_for_direct_requests(): void
    {
        $nobody = User::factory()->create();
        $this->actingAs($nobody);

        foreach (array_filter(Masters::all(), fn ($m) => $m::routePrefix() === 'org') as $key => $master) {
            $id = $master::model()::query()->value('id');
            foreach ([route("org.{$key}.index"), route("org.{$key}.create"), route("org.{$key}.show", $id)] as $url) {
                $this->get($url)->assertForbidden();
            }
        }
        $this->get(route('org.company.show'))->assertForbidden();

        // view does not imply create
        $this->actingAs($this->userWithPermissions('org.departments.view'));
        $this->get(route('org.departments.index'))->assertOk();
        $this->get(route('org.departments.create'))->assertForbidden();
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get(route('org.departments.index'))->assertRedirect(route('core.auth.login'));
        $this->get(route('org.company.show'))->assertRedirect(route('core.auth.login'));
    }

    public function test_the_administration_workspace_groups_organisation_links_by_permission(): void
    {
        $page = $this->actingAs($this->all())->get(route('core.workspaces.show', 'administration'))->assertOk()
            ->assertSeeInOrder(['Access Management', 'Users', 'Roles', 'User Access', 'Organisation', 'Company', 'Factory Locations', 'Business Divisions', 'Operational Sections', 'Departments', 'Designations', 'Cost Centres', 'System Management', 'Activity Log', 'System Settings', 'Financial Years'])
            ->assertDontSee('Role Permissions');

        $sidebar = (preg_match('/<aside.*?<\/aside>/s', $page->getContent(), $m) ? $m[0] : '');
        foreach (['Departments', 'Cost Centres', 'Financial Years', 'Company'] as $label) {
            $this->assertStringNotContainsString(">{$label}<", $sidebar, 'submodules never appear in the sidebar');
        }

        $this->actingAs($this->userWithPermissions('org.financial-years.view'))->get(route('core.workspaces.show', 'administration'))
            ->assertSee('Financial Years')->assertSee('System Management')->assertDontSee('Departments')->assertDontSee('Access Management');
    }

    public function test_a_department_is_created_edited_and_deactivated_from_the_record_page(): void
    {
        $this->actingAs($this->all());

        Livewire::test(MasterRecord::class, ['master' => 'departments'])
            ->set('form.code', 'qa')->set('form.name', 'Quality Assurance')->set('form.parent_id', (string) Department::where('code', 'OPS')->value('id'))
            ->call('save')->assertHasNoErrors()->assertRedirect();
        $dept = Department::where('code', 'QA')->firstOrFail();
        $this->assertSame('Operations', $dept->parent->name);
        $this->assertTrue($dept->is_active);

        Livewire::test(MasterRecord::class, ['master' => 'departments', 'record' => $dept->id])
            ->assertSet('form.name', 'Quality Assurance')
            ->set('form.name', 'Quality Assurance & Control')->call('save')->assertHasNoErrors()
            ->call('setActive', false);
        $dept->refresh();
        $this->assertSame('Quality Assurance & Control', $dept->name);
        $this->assertFalse($dept->is_active);
        $this->assertSame(['org.department.created', 'org.department.updated', 'org.department.deactivated'], AuditLog::query()->where('entity_type', 'Department')->orderBy('id')->pluck('event')->all());
    }

    public function test_errors_show_on_the_field_and_nothing_is_saved(): void
    {
        $this->actingAs($this->all());

        Livewire::test(MasterRecord::class, ['master' => 'departments'])
            ->set('form.code', 'HR')->set('form.name', '')->call('save')->assertHasErrors(['form.code', 'form.name']);
        $this->assertSame(1, Department::where('code', 'HR')->count());

        Livewire::test(MasterRecord::class, ['master' => 'departments', 'record' => Department::where('code', 'PROD')->value('id')])
            ->set('form.parent_id', (string) Department::where('code', 'KNITTING')->value('id'))->call('save')->assertHasErrors('form.parent_id');
    }

    public function test_viewers_see_read_only_records_and_cannot_save(): void
    {
        $this->actingAs($this->userWithPermissions('org.designations.view'));
        $record = Designation::first();

        Livewire::test(MasterRecord::class, ['master' => 'designations', 'record' => $record->id])
            ->assertDontSee('wire:click="save"', false)
            ->set('form.name', 'Hacked')->call('save');
        $this->assertNotSame('Hacked', $record->refresh()->name);
    }

    public function test_the_list_supports_search_filters_sorting_paging_and_counts(): void
    {
        $this->actingAs($this->all());

        Livewire::test(MasterIndex::class, ['master' => 'departments'])
            ->assertSee('Showing 1–15 of 17 departments')
            ->set('perPage', 10)->assertSee('Showing 1–10 of 17')
            ->set('search', 'knit')->assertSee('Knitting')->assertDontSee('Sales &amp; Marketing', false)
            ->set('search', '')->set('draftField', 'division')->set('draftValue', (string) BusinessDivision::where('code', 'GARMENT')->value('id'))->call('addFilter')->assertSee('Garment')->assertDontSee('Dispatch')
            ->call('clearFilters')->call('sortBy', 'name')->assertSet('sort', 'name')->assertSet('dir', 'asc')
            ->call('sortBy', 'name')->assertSet('dir', 'desc')
            ->call('sortBy', 'description')->assertSet('sort', 'name'); // not a sortable column
    }

    public function test_page_size_is_limited_to_the_allowed_values(): void
    {
        $this->actingAs($this->all());
        Livewire::test(MasterIndex::class, ['master' => 'designations'])->set('perPage', 100000)->assertSet('perPage', 15);
    }

    public function test_tree_view_shows_the_hierarchy_for_hierarchical_masters_only(): void
    {
        $this->actingAs($this->all());

        Livewire::test(MasterIndex::class, ['master' => 'departments'])->set('view', 'tree')
            ->assertSee('Linking')->assertSeeHtml('└')->assertSee('17 departments');
        Livewire::test(MasterIndex::class, ['master' => 'cost-centres'])->set('view', 'tree')->assertSee('Main - BPL')->assertSeeHtml('└');
        Livewire::test(MasterIndex::class, ['master' => 'designations'])->set('view', 'tree')->assertSet('view', 'list');
    }

    public function test_rows_can_be_selected_and_bulk_deactivated_with_per_record_rules(): void
    {
        $this->actingAs($this->all());
        $linking = Department::where('code', 'LINKING')->value('id');
        $knitting = Department::where('code', 'KNITTING')->value('id');   // has active children: must be skipped
        $sales = Department::where('code', 'SALES')->value('id');

        $list = Livewire::test(MasterIndex::class, ['master' => 'departments'])
            ->set('selectPage', true)->assertCount('selected', 15)->call('clearSelection')->assertSet('selected', [])
            ->set('selected', [(string) $linking, (string) $knitting, (string) $sales])->call('askBulk', 'deactivate')->call('applyBulk');

        $list->assertSet('selected', []);
        $this->assertFalse(Department::find($linking)->is_active);
        $this->assertFalse(Department::find($sales)->is_active);
        $this->assertTrue(Department::find($knitting)->is_active, 'blocked by its active child');
    }

    public function test_bulk_actions_need_the_deactivate_permission(): void
    {
        $this->actingAs($this->userWithPermissions('org.departments.view', 'org.departments.update'));
        $id = Department::where('code', 'SALES')->value('id');

        Livewire::test(MasterIndex::class, ['master' => 'departments'])->set('selected', [(string) $id])->call('askBulk', 'deactivate')->call('applyBulk');
        $this->assertTrue(Department::find($id)->is_active);
    }

    public function test_financial_year_page_offers_state_changes_to_authorised_users(): void
    {
        $this->actingAs($this->all());
        $year = FinancialYear::sole();

        Livewire::test(MasterRecord::class, ['master' => 'financial-years', 'record' => $year->id])
            ->assertSee('Current')->assertSee('Basic Info');

        $next = app(SaveFinancialYear::class)->execute($this->all(), ['name' => '2027/2028', 'start_date' => '2027-04-01', 'end_date' => '2028-03-31']);
        Livewire::test(MasterRecord::class, ['master' => 'financial-years', 'record' => $next->id])->call('yearAction', 'current');
        $this->assertTrue($next->refresh()->is_current);
        $this->assertFalse($year->refresh()->is_current);
    }

    public function test_the_record_page_shows_the_activity_timeline_only_with_audit_permission(): void
    {
        $dept = Department::where('code', 'SALES')->first();
        app(SaveDepartment::class)->execute($this->all(), ['code' => 'SALES', 'name' => 'Sales Team', 'parent_id' => $dept->parent_id], $dept);

        $this->actingAs($this->userWithPermissions('org.departments.view', 'core.audit.view'));
        Livewire::test(MasterRecord::class, ['master' => 'departments', 'record' => $dept->id])->assertSee('changed the value of Name from Sales to Sales Team');

        $this->actingAs($this->userWithPermissions('org.departments.view'));
        Livewire::test(MasterRecord::class, ['master' => 'departments', 'record' => $dept->id])->assertDontSee('changed the value')->assertDontSee('Activity');
    }

    public function test_core_pages_still_work_for_existing_flows(): void
    {
        $this->actingAs($this->all());
        foreach (['core.home', 'core.users.index', 'core.roles.index', 'core.audit.index', 'core.settings.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('core.home'))->assertSee('2026/2027');   // Home reads the administrator-designated current year
    }
}
