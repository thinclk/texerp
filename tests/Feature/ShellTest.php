<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Core\Livewire\Account\Appearance;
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

    public function test_pages_render_with_the_shell_for_authorised_users(): void
    {
        $super = $this->superAdmin();
        $this->actingAs($super);

        foreach (['/', '/workspace/administration', '/admin/users', '/admin/users/create', '/admin/roles', '/admin/activity-log', '/admin/settings', '/account/profile', '/account/password', '/account/appearance'] as $url) {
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
