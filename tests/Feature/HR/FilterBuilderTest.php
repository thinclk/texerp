<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Livewire\Documents;
use App\Modules\HR\Livewire\Employees\Index;
use App\Modules\Organisation\Livewire\AccessIndex;
use App\Modules\Organisation\Livewire\MasterIndex;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\Designation;
use Livewire\Livewire;

class FilterBuilderTest extends HrTestCase
{
    public function test_a_filter_is_built_from_field_condition_and_value_and_shown_as_a_chip(): void
    {
        $admin = $this->hrUser();
        $this->makeEmployee($admin, ['first_name' => 'Alpha']);
        $this->makeEmployee($admin, ['first_name' => 'Beta', 'employment_type_id' => $this->type('CONTRACT')->id]);
        $this->actingAs($admin);

        $page = Livewire::test(Index::class)->set('draftField', 'type')->assertSet('draftOp', 'is');
        $page->set('draftValue', (string) $this->type('CONTRACT')->id)->call('addFilter')
            ->assertSee('Employment type')->assertSee('is')->assertSee('Contract')->assertSee('Beta')->assertDontSee('Alpha Perera')
            ->assertSet('draftField', '');

        $page->set('draftField', 'type')->set('draftOp', 'not')->set('draftValue', (string) $this->type('CONTRACT')->id)->call('addFilter');
        $this->assertCount(2, $page->get('filters'));
        $page->assertDontSee('Beta Perera')->assertDontSee('Alpha Perera'); // contradictory conditions combine with AND

        $page->call('removeFilter', 0)->assertSee('Alpha Perera')->assertDontSee('Beta Perera');
        $page->call('clearFilters')->assertSee('Alpha Perera')->assertSee('Beta Perera');
    }

    public function test_date_conditions_and_is_not_include_rows_without_a_value(): void
    {
        $admin = $this->hrUser();
        $this->makeEmployee($admin, ['first_name' => 'Old', 'date_of_joining' => '2020-01-10']);
        $this->makeEmployee($admin, ['first_name' => 'New', 'date_of_joining' => '2026-06-01', 'designation_id' => Designation::value('id')]);
        $this->actingAs($admin);
        $f = fn (string $field, string $op, string $v) => Livewire::test(Index::class)->set('filters', [['field' => $field, 'op' => $op, 'value' => $v]]);

        $f('joined', 'before', '2021-01-01')->assertSee('Old Perera')->assertDontSee('New Perera');
        $f('joined', 'after', '2021-01-01')->assertSee('New Perera')->assertDontSee('Old Perera');
        $f('joined', 'on', '2026-06-01')->assertSee('New Perera')->assertDontSee('Old Perera');
        $f('designation', 'not', (string) Designation::value('id'))->assertSee('Old Perera')->assertDontSee('New Perera');
    }

    public function test_unknown_fields_conditions_and_values_from_the_url_are_ignored(): void
    {
        $admin = $this->hrUser();
        $this->makeEmployee($admin, ['first_name' => 'Alpha']);
        $this->actingAs($admin);
        Livewire::test(Index::class)->set('filters', [
            ['field' => 'password', 'op' => 'is', 'value' => 'x'], ['field' => 'category', 'op' => 'drop table', 'value' => 'temporary'],
            ['field' => 'category', 'op' => 'is', 'value' => 'not-a-category'], 'garbage',
        ])->assertSee('Alpha Perera');
        // an invalid draft is refused with a message and adds nothing
        $page = Livewire::test(Index::class)->set('draftField', 'category')->call('addFilter')->assertHasErrors('draftValue');
        $this->assertSame([], $page->get('filters'));
    }

    public function test_epf_is_not_offered_as_a_filter_without_epf_permission(): void
    {
        $this->makeEmployee($this->hrUser());
        $this->actingAs($this->hrUser('hr.epf.view'));
        $page = Livewire::test(Index::class);
        $this->assertArrayNotHasKey('epf', $page->instance()->filterBuilderData()['fields']);
        $page->set('filters', [['field' => 'epf', 'op' => 'is', 'value' => 'registered']])->assertSee('Perera'); // ignored, not applied
    }

    public function test_filters_never_widen_the_division_scope(): void
    {
        $admin = $this->hrUser();
        $garmentDept = Department::where('division_id', $this->division('GARMENT')->id)->firstOrFail();
        $this->makeEmployee($admin, ['first_name' => 'Garmenter', 'division_id' => $this->division('GARMENT')->id, 'department_id' => $garmentDept->id]);
        $this->actingAs($this->restrictToDivisions($this->hrUser(), 'KNIT'));
        Livewire::test(Index::class)->set('filters', [['field' => 'division', 'op' => 'is', 'value' => (string) $this->division('GARMENT')->id]])->assertDontSee('Garmenter');
        Livewire::test(Index::class)->set('filters', [['field' => 'division', 'op' => 'not', 'value' => (string) $this->division('KNIT')->id]])->assertDontSee('Garmenter');
    }

    public function test_the_other_lists_use_the_builder_too(): void
    {
        $this->actingAs($this->hrUser());
        $this->get(route('hr.documents.index'))->assertOk()->assertSee('Filter');
        $this->get(route('hr.transfers.index'))->assertOk()->assertSee('Filter');
        $this->get(route('hr.assignments.index'))->assertOk()->assertSee('Filter');
        $this->get(route('hr.employment-types.index'))->assertOk()->assertSee('Filter');
        Livewire::test(Documents::class)->set('draftField', 'expiry')->set('draftValue', 'expired')->call('addFilter')->assertSee('Expiry status')->assertSee('Expired');
        Livewire::test(MasterIndex::class, ['master' => 'employment-types'])
            ->set('draftField', 'status')->set('draftValue', 'inactive')->call('addFilter')->assertDontSee('Full-time');
    }

    public function test_every_list_page_has_the_search_box_and_filter_button(): void
    {
        $this->actingAs($this->superAdmin());
        foreach (['core.users.index', 'core.roles.index', 'core.audit.index', 'org.access.index', 'hr.employees.index', 'hr.confirmations.index', 'hr.transfers.index', 'hr.assignments.index', 'hr.documents.index', 'org.departments.index', 'hr.employment-types.index'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('Filter')->assertSee('type="search"', false);
        }
    }

    public function test_users_roles_audit_and_access_pages_filter_through_the_builder(): void
    {
        $this->actingAs($this->superAdmin());
        $role = Role::create(['name' => 'Zeta Role', 'guard_name' => 'web', 'description' => 'zzz']);
        $holder = User::factory()->create(['name' => 'Zed Holder']);
        $holder->assignRole($role);
        User::factory()->create(['name' => 'Other Person']);
        app(AuditLogger::class)->record('test.event', null, null, null, null, 'Zeta Record');
        app(AuditLogger::class)->record('test.event', null, null, null, null, 'Plain Record');
        $by = fn (string $class, string $field, string $op, string $value) => Livewire::test($class)->set('filters', [['field' => $field, 'op' => $op, 'value' => $value]]);

        $by(\App\Modules\Core\Livewire\Users\Index::class, 'role', 'is', (string) $role->id)->assertSee('Zed Holder')->assertDontSee('Other Person');
        $by(\App\Modules\Core\Livewire\Users\Index::class, 'name', 'contains', 'Other')->assertSee('Other Person')->assertDontSee('Zed Holder');
        $by(AccessIndex::class, 'role', 'is', (string) $role->id)->assertSee('Zed Holder')->assertDontSee('Other Person');
        $by(\App\Modules\Core\Livewire\Roles\Index::class, 'name', 'contains', 'Zeta')->assertSee('Zeta Role');
        $by(\App\Modules\Core\Livewire\Roles\Index::class, 'protected', 'is', 'yes')->assertDontSee('Zeta Role');
        $by(\App\Modules\Core\Livewire\Audit\Index::class, 'record', 'contains', 'Zeta')->assertSee('Zeta Record')->assertDontSee('Plain Record');
    }
}
