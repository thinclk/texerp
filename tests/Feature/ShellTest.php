<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Core\Livewire\Account\Appearance;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\Core\Navigation\NavItem;
use Livewire\Livewire;
use Tests\TestCase;

class ShellTest extends TestCase
{
    public function test_home_shows_identity_and_financial_year_without_fake_metrics(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Jane Doe']))->get(route('core.home'))
            ->assertOk()
            ->assertSee('Welcome, Jane Doe')
            ->assertSee('Bluetex Private Limited')
            ->assertSee('Financial year')
            ->assertDontSee('Active users')
            ->assertSee('No modules available yet');
    }

    public function test_home_counts_come_from_real_data_and_only_for_authorised_users(): void
    {
        User::factory()->count(2)->create();
        $viewer = $this->userWithPermissions('core.users.view'); // 3 active in total

        $this->actingAs($viewer)->get(route('core.home'))->assertSee('Active users')->assertSee('3')->assertDontSee('Roles');
    }

    public function test_navigation_only_lists_what_the_user_may_open(): void
    {
        $plain = User::factory()->create();
        $this->actingAs($plain)->get(route('core.home'))
            ->assertSee('My Profile')->assertSee('Change Password')->assertSee('Appearance')->assertSee('Sign Out')
            ->assertDontSee('Activity Log')->assertDontSee('System Settings')->assertDontSee('Role Permissions')->assertDontSee('/admin/permissions');

        $admin = $this->userWithPermissions('core.users.view', 'core.audit.view');
        $this->actingAs($admin)->get(route('core.home'))->assertSee('Users')->assertSee('Activity Log')->assertDontSee('System Settings');
    }

    public function test_registry_hides_unavailable_unroutable_and_unpermitted_items(): void
    {
        $registry = new NavigationRegistry;
        $registry->register(
            new NavItem('a', 'Visible', 'home', 'core.home'),
            new NavItem('b', 'Not ready', 'home', 'core.home', available: false),
            new NavItem('c', 'No route yet', 'home', 'future.module.index'),
            new NavItem('d', 'Needs permission', 'home', 'core.home', permission: 'core.users.view'),
            new NavItem('e', 'Child', 'home', 'core.home', parent: 'a'),
        );
        $user = User::factory()->create();

        $tree = $registry->for($user);

        $this->assertSame(['a'], array_map(fn ($e) => $e['item']->key, $tree['Workspace']));
        $this->assertSame(['e'], array_map(fn ($c) => $c->key, $tree['Workspace'][0]['children']));
        $this->assertSame([], $registry->for(null));
    }

    public function test_pages_render_with_the_shell_for_authorised_users(): void
    {
        $super = $this->superAdmin();
        $this->actingAs($super);

        foreach (['/', '/admin/users', '/admin/users/create', '/admin/roles', '/admin/activity-log', '/admin/settings', '/account/profile', '/account/password', '/account/appearance'] as $url) {
            $this->get($url)->assertOk()->assertSee('Skip to content')->assertSee('Sign Out');
        }
    }

    public function test_health_endpoint_responds(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_theme_preference_is_saved_to_the_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('core.account.theme.update'), ['theme' => 'dark'])->assertOk();
        $this->assertSame('dark', $user->refresh()->preferred_theme->value);

        $this->postJson(route('core.account.theme.update'), ['theme' => 'neon'])->assertStatus(422);
    }

    public function test_appearance_preferences_are_validated(): void
    {
        $this->actingAs($user = User::factory()->create());

        Livewire::test(Appearance::class)->set('theme', 'dark')->set('locale', 'en')->call('save');
        $this->assertSame('dark', $user->refresh()->preferred_theme->value);

        Livewire::test(Appearance::class)->set('locale', 'xx')->call('save')->assertHasErrors('locale');
    }
}
