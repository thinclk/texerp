<?php

namespace Tests\Feature\Navigation;

use App\Models\User;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\Core\Navigation\NavItem;
use App\Modules\Core\Navigation\Workspace;
use Tests\TestCase;

class WorkspaceNavigationTest extends TestCase
{
    private function admin(): User
    {
        return $this->userWithPermissions('core.users.view', 'core.users.create', 'core.roles.view', 'core.audit.view', 'core.settings.view');
    }

    private function sidebar(string $html): string
    {
        preg_match('/<aside.*?<\/aside>/s', $html, $m);

        return $m[0] ?? '';
    }

    public function test_sidebar_lists_only_top_level_workspaces_never_submodules(): void
    {
        $html = $this->actingAs($this->admin())->get(route('core.home'))->assertOk()->getContent();
        $sidebar = $this->sidebar($html);

        $this->assertStringContainsString('>Home<', $sidebar);
        $this->assertStringContainsString('>Administration<', $sidebar);
        foreach (['Users', 'Roles', 'Activity Log', 'System Settings', 'Role Permissions', 'My Profile', 'Change Password', 'Appearance', 'Sign Out'] as $label) {
            $this->assertStringNotContainsString(">{$label}<", $sidebar, "{$label} must not be in the sidebar");
        }
        $this->assertSame(0, substr_count($sidebar, '<form'), 'no account/sign-out form in the sidebar');
    }

    public function test_only_home_is_shown_to_a_user_with_no_administration_access(): void
    {
        $html = $this->actingAs(User::factory()->create())->get(route('core.home'))->getContent();

        $this->assertStringContainsString('>Home<', $this->sidebar($html));
        $this->assertStringNotContainsString('Administration', $this->sidebar($html));
        $this->actingAs(User::factory()->create())->get(route('core.workspaces.show', 'administration'))->assertForbidden();
    }

    public function test_administration_landing_page_groups_links_into_sections(): void
    {
        $this->actingAs($this->admin())->get(route('core.workspaces.show', 'administration'))
            ->assertOk()
            ->assertSeeInOrder(['Access Management', 'Users', 'Roles', 'System Management', 'Activity Log', 'System Settings'])
            ->assertSee(route('core.users.index'), false)->assertSee(route('core.roles.index'), false)
            ->assertSee(route('core.audit.index'), false)->assertSee(route('core.settings.index'), false)
            ->assertSee('New User')
            ->assertDontSee('Role Permissions');
    }

    public function test_links_and_shortcuts_follow_permissions(): void
    {
        $viewer = $this->userWithPermissions('core.users.view');

        $this->actingAs($viewer)->get(route('core.workspaces.show', 'administration'))
            ->assertOk()->assertSee('Access Management')->assertSee(route('core.users.index'), false)
            ->assertDontSee('System Management')->assertDontSee(route('core.roles.index'), false)
            ->assertDontSee(route('core.audit.index'), false)->assertDontSee('New User');
    }

    public function test_dashboard_figures_are_real_and_only_for_data_the_user_may_see(): void
    {
        AuditLog::create(['event' => 'x.y']);
        $users = $this->userWithPermissions('core.users.view');

        $page = $this->actingAs($users)->get(route('core.workspaces.show', 'administration'))->assertOk();
        $page->assertSee('Active users')->assertDontSee('Roles')->assertDontSee('Activity in the last 24 hours');

        $auditor = $this->userWithPermissions('core.audit.view');
        $this->actingAs($auditor)->get(route('core.workspaces.show', 'administration'))
            ->assertSee('Activity in the last 24 hours')->assertDontSee('Active users');
    }

    public function test_unknown_workspaces_are_404_and_home_redirects_to_its_own_page(): void
    {
        $this->actingAs($this->admin());

        $this->get('/workspace/human-resources')->assertNotFound(); // not implemented, no placeholder
        $this->get('/workspace/home')->assertRedirect(route('core.home'));
        auth()->logout();
        $this->get(route('core.workspaces.show', 'administration'))->assertRedirect(route('core.auth.login'));
    }

    public function test_existing_pages_are_still_protected_by_their_own_permissions(): void
    {
        // Seeing (or not seeing) a workspace link never grants or removes access to the routes.
        $this->actingAs($this->userWithPermissions('core.users.view'));
        foreach (['/admin/roles', '/admin/activity-log', '/admin/settings', '/admin/users/create'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get('/admin/users')->assertOk();
    }

    public function test_account_items_live_in_the_profile_menu_not_the_sidebar(): void
    {
        $html = $this->actingAs(User::factory()->create())->get(route('core.home'))->getContent();

        foreach (['My Profile', 'Change Password', 'Appearance', 'Sign Out'] as $label) {
            $this->assertStringContainsString($label, $html);
            $this->assertStringNotContainsString(">{$label}<", $this->sidebar($html));
        }
    }

    public function test_active_workspace_is_highlighted_on_its_subpages(): void
    {
        $html = $this->actingAs($this->admin())->get(route('core.users.index'))->getContent();

        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*<svg[^>]*>.*?<\/svg>\s*<span[^>]*>Administration<\/span>/s', $this->sidebar($html));
    }

    public function test_registry_hides_unavailable_unroutable_and_unpermitted_items_and_empty_workspaces(): void
    {
        $registry = new NavigationRegistry;
        $registry->registerWorkspace(
            new Workspace('home', 'Home', 'home', order: 10, alwaysVisible: true, route: 'core.home'),
            new Workspace('hr', 'Human Resources', 'users', order: 20, sections: ['Employee Management']),
            new Workspace('stock', 'Inventory', 'box', order: 30),
        );
        $registry->register(
            new NavItem('a', 'Visible', 'home', 'core.home', 'hr', 'Employee Management'),
            new NavItem('b', 'Not ready', 'home', 'core.home', 'stock', available: false),
            new NavItem('c', 'No route yet', 'home', 'future.module.index', 'stock'),
            new NavItem('d', 'Needs permission', 'home', 'core.home', 'stock', permission: 'core.users.view'),
        );
        $user = User::factory()->create();

        $this->assertSame(['home', 'hr'], array_map(fn ($w) => $w->key, $registry->workspaces($user)));
        $this->assertSame([], $registry->workspaces(null));
        $this->assertNull($registry->workspace('stock', $user));
        $landing = $registry->landing($registry->workspace('hr', $user), $user);
        $this->assertSame(['Employee Management'], array_keys($landing['sections']));
    }

    public function test_a_workspace_can_come_from_any_module_without_changing_core(): void
    {
        $registry = new NavigationRegistry;
        $registry->registerWorkspace(new Workspace('human-resources', 'Human Resources', 'users', sections: ['Attendance and Leave', 'Payroll']));
        $registry->register(
            new NavItem('attendance', 'Attendance', 'clipboard', 'core.home', 'human-resources', 'Attendance and Leave', module: 'attendance', order: 10),
            new NavItem('payroll', 'Salary Slips', 'clipboard', 'core.home', 'human-resources', 'Payroll', module: 'payroll', order: 10),
        );
        $user = User::factory()->create();

        $this->assertSame(['Attendance and Leave', 'Payroll'], array_keys($registry->landing($registry->workspace('human-resources', $user), $user)['sections']));
    }
}
