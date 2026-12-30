<?php

namespace Tests\Feature;

use App\Support\CreateLink;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_create_entry_is_offered_only_to_users_who_may_create(): void
    {
        $this->seed(PermissionSeeder::class);

        $this->actingAs($this->userWithPermissions('hr.employees.create'));
        $this->assertSame(route('hr.employees.create'), CreateLink::for(CreateLink::keyFor('form.employee_id'))['url']);
        $this->assertNull(CreateLink::for(CreateLink::keyFor('form.employment_type_id')));
        $this->assertNull(CreateLink::for(CreateLink::keyFor('form.gender')));
    }

    public function test_a_dropdown_lists_the_create_entry_on_a_new_record(): void
    {
        $this->seed(PermissionSeeder::class);

        $this->actingAs($this->userWithPermissions('org.departments.view', 'org.departments.create', 'org.divisions.create'))
            ->get(route('org.departments.create'))->assertOk()
            ->assertSee('data-create-url="'.route('org.divisions.create').'"', false)
            ->assertSee('data-create-url="'.route('org.departments.create').'"', false);
    }
}
