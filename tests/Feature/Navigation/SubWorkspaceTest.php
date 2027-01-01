<?php

namespace Tests\Feature\Navigation;

use App\Models\User;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\Core\Navigation\NavItem;
use App\Modules\Core\Navigation\Workspace;
use Tests\Feature\HR\HrTestCase;

class SubWorkspaceTest extends HrTestCase
{
    private function sidebar(string $url): string
    {
        preg_match('/<aside.*?<\/aside>/s', $this->get($url)->assertOk()->getContent(), $m);

        return $m[0] ?? '';
    }

    private function current(string $label, string $sidebar): void
    {
        $this->assertSame(1, preg_match_all('/aria-current="page"/', $sidebar));
        $this->assertMatchesRegularExpression('/title="'.preg_quote(e($label), '/').'"\s+aria-current="page"/', $sidebar);
    }

    public function test_the_sidebar_lists_the_hr_areas_but_no_lists_records_or_future_modules(): void
    {
        $this->actingAs($this->superAdmin());
        $sidebar = $this->sidebar(route('core.home'));

        foreach (['Human Resources', 'Employee Lifecycle', 'Shifts &amp; Attendance', 'Leave &amp; Overtime', 'Payroll', 'HR Configuration'] as $label) {
            $this->assertStringContainsString(">{$label}<", $sidebar);
        }
        foreach (['Employees', 'Daily Attendance', 'Shift Types', 'Employee Grades', 'Salary Slips', 'Leave Management'] as $label) {
            $this->assertStringNotContainsString(">{$label}<", $sidebar);
        }
        $this->assertStringContainsString('aria-controls="nav-hr"', $sidebar);
    }

    public function test_reserved_workspaces_are_not_routable_even_for_a_super_administrator(): void
    {
        app(NavigationRegistry::class)->registerWorkspace(new Workspace('hr-later', 'Later', 'columns', parent: 'hr', available: false));
        $this->actingAs($this->superAdmin());
        $this->get('/workspace/hr-later')->assertNotFound();
    }

    public function test_every_area_has_its_own_dashboard_and_the_overview_lists_areas_not_masters(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get(route('hr.dashboard'))->assertOk()->assertSee('Workforce by division')->assertSee(route('core.workspaces.show', 'hr-time'), false)
            ->assertDontSee(route('hr.employment-types.index'), false)->assertDontSee(route('hr.employees.create'), false);
        $this->get(route('core.workspaces.show', 'hr-lifecycle'))->assertOk()->assertSee('Joining and departures, last 6 months')
            ->assertSee(route('hr.employees.index'), false)->assertDontSee(route('hr.roster.index'), false);
        $this->get(route('core.workspaces.show', 'hr-time'))->assertOk()->assertSee('Requires attention')->assertDontSee('Scheduled versus present')
            ->assertSee(route('hr.roster.index'), false)->assertSee(route('attendance.records.index'), false)
            ->assertDontSee(route('hr.working-time-rules.index'), false);
        $this->get(route('core.workspaces.show', 'hr-config'))->assertOk()
            ->assertSeeInOrder(['Employment', 'Pay', 'Time &amp; Attendance', 'General'], false)
            ->assertSee(route('hr.working-time-rules.index'), false)->assertSee(route('attendance.settings.index'), false);
        $this->get('/workspace/hr')->assertRedirect(route('hr.dashboard'));
    }

    public function test_the_active_area_and_breadcrumbs_follow_the_page(): void
    {
        $this->actingAs($this->superAdmin());

        foreach ([
            ['Employee Lifecycle', 'hr-lifecycle', route('hr.employees.index')],
            ['Employee Lifecycle', 'hr-lifecycle', route('hr.employees.create')],
            ['Shifts & Attendance', 'hr-time', route('attendance.records.index')],
            ['Shifts & Attendance', 'hr-time', route('hr.shift-types.index')],
            ['HR Configuration', 'hr-config', route('hr.working-time-rules.index')],
            ['Shifts & Attendance', 'hr-time', route('attendance.settings.index')],
        ] as [$label, $key, $url]) {
            $this->current($label, $this->sidebar($url));
            preg_match('/<nav aria-label="Breadcrumb".*?<\/nav>/s', $this->get($url)->getContent(), $m);
            $this->assertStringContainsString('href="'.route('hr.dashboard').'"', $m[0], $url);
            $this->assertStringContainsString('href="'.route('core.workspaces.show', $key).'"', $m[0], $url);
        }
        $this->current('Human Resources', $this->sidebar(route('hr.dashboard')));
    }

    public function test_a_user_sees_only_the_areas_holding_something_they_may_use(): void
    {
        $user = $this->userWithPermissions('attendance.records.view');
        $this->actingAs($user);

        $sidebar = $this->sidebar(route('core.home'));
        $this->assertStringContainsString('>Shifts &amp; Attendance<', $sidebar);
        $this->assertStringNotContainsString('Employee Lifecycle', $sidebar);
        $this->assertStringNotContainsString('HR Configuration', $sidebar);
        // Without the overview permission the parent leads to the first area, and the overview stays closed.
        $this->assertStringNotContainsString('href="'.route('hr.dashboard').'"', $sidebar);
        $this->get(route('hr.dashboard'))->assertForbidden();
        $this->get(route('core.workspaces.show', 'hr-lifecycle'))->assertForbidden();
        $this->get(route('core.workspaces.show', 'hr-config'))->assertForbidden();
        $this->get(route('core.workspaces.show', 'hr-time'))->assertOk()->assertDontSee('Present today')->assertDontSee(route('hr.roster.index'), false);

        $this->actingAs(User::factory()->create());
        $this->assertStringNotContainsString('Human Resources', $this->sidebar(route('core.home')));
    }

    public function test_area_figures_follow_scope_and_permission(): void
    {
        $admin = $this->hrUser();
        $this->makeEmployee($admin);
        $nav = app(NavigationRegistry::class);
        $figures = fn (User $u) => $nav->landing($nav->workspace('hr-lifecycle', $u), $u);

        $all = $figures($admin);
        $this->assertSame(1, collect($all['stats'])->firstWhere('label', 'Active employees')['value']);

        $elsewhere = $this->restrictToDivisions($this->hrUser(), 'GARMENT');
        $scoped = $figures($elsewhere);
        $this->assertSame(0, collect($scoped['stats'])->firstWhere('label', 'Active employees')['value']);
        foreach ($scoped['charts'] as $chart) {
            $values = collect($chart['points'] ?? [])->flatMap(fn ($p) => $p['values']);
            // A donut keeps its categories, all at zero.
            $this->assertSame(0, collect($chart['items'] ?? [])->sum('value'), $chart['title']);
            $this->assertSame([], $chart['rows'] ?? [], $chart['title']);
            $this->assertSame(0, $values->sum(), $chart['title']);
        }

        $noEmployees = $figures($this->userWithPermissions('hr.assignments.view'));
        $this->assertSame([], $noEmployees['stats']);
        $this->assertSame([], $noEmployees['charts']);
    }

    public function test_any_module_can_add_sub_workspaces_and_contribute_figures(): void
    {
        $registry = new NavigationRegistry;
        $registry->registerWorkspace(
            new Workspace('stock', 'Inventory', 'columns'),
            new Workspace('stock-yarn', 'Yarn', 'columns', parent: 'stock'),
            new Workspace('stock-later', 'Later', 'columns', parent: 'stock', available: false),
        );
        $registry->register(new NavItem('y', 'Yarn lots', 'home', 'core.home', 'stock-yarn'), new NavItem('l', 'Hidden', 'home', 'core.home', 'stock-later'));
        $registry->provide('stock-yarn', stats: fn () => [['label' => 'Lots', 'value' => 3]]);
        $user = User::factory()->create();

        $this->assertSame(['stock'], array_map(fn ($w) => $w->key, $registry->workspaces($user)));
        $this->assertSame(['stock-yarn'], array_map(fn ($w) => $w->key, $registry->children('stock', $user)));
        $this->assertSame('Lots', $registry->landing($registry->workspace('stock-yarn', $user), $user)['stats'][0]['label']);
        $this->assertSame(['Home', 'Inventory', 'Yarn'], array_keys($registry->trail('stock-yarn', $user)));
    }
}
