<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Modules\Core\Actions\Settings\UpdateSystemSettings;
use App\Modules\Core\Livewire\Settings\Index;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\Settings;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SystemSettingsTest extends TestCase
{
    private function editor(): User
    {
        return $this->userWithPermissions('core.settings.view', 'core.settings.update');
    }

    public function test_the_settings_table_has_exactly_id_name_and_value(): void
    {
        $this->assertSame(['id', 'name', 'value'], Schema::getColumnListing('settings'));
    }

    public function test_without_a_row_the_configuration_default_applies(): void
    {
        $this->assertSame((int) config('tex.auth.max_login_attempts'), app(Settings::class)->get('auth_max_login_attempts'));
        $this->assertFalse(app(Settings::class)->isCustomised('auth_max_login_attempts'));
    }

    public function test_saved_values_are_stored_in_the_table_and_win_over_the_default(): void
    {
        app(UpdateSystemSettings::class)->execute($this->editor(), ['auth_max_login_attempts' => '8', 'auth_lockout_seconds' => 120]);

        $this->assertSame('8', Setting::where('name', 'auth_max_login_attempts')->value('value'));
        $this->assertSame(8, app(Settings::class)->get('auth_max_login_attempts'));
        $this->assertSame(120, app(Settings::class)->get('auth_lockout_seconds'));
        $this->assertTrue(app(Settings::class)->isCustomised('auth_lockout_seconds'));
    }

    public function test_changes_are_audited_and_unchanged_saves_are_not(): void
    {
        $editor = $this->editor();
        app(UpdateSystemSettings::class)->execute($editor, ['auth_max_login_attempts' => 9]);
        app(UpdateSystemSettings::class)->execute($editor, ['auth_max_login_attempts' => 9]);

        $logs = AuditLog::where('event', 'settings.updated')->get();
        $this->assertCount(1, $logs);
        $this->assertSame(9, $logs[0]->new_values['auth_max_login_attempts']);
        $this->assertSame($editor->id, $logs[0]->user_id);
    }

    public function test_values_are_validated_and_unknown_names_are_ignored(): void
    {
        foreach ([['auth_max_login_attempts' => 1], ['auth_max_login_attempts' => 'many'], ['auth_lockout_seconds' => 5], ['auth_max_attempts_per_ip' => 100000]] as $bad) {
            try {
                app(UpdateSystemSettings::class)->execute($this->editor(), $bad + ['auth_max_login_attempts' => 5, 'auth_max_attempts_per_account' => 10, 'auth_max_attempts_per_ip' => 30, 'auth_lockout_seconds' => 60]);
                $this->fail('accepted '.json_encode($bad));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, Setting::count());
    }

    public function test_changing_settings_needs_the_update_permission(): void
    {
        $this->expectException(AuthorizationException::class);
        app(UpdateSystemSettings::class)->execute($this->userWithPermissions('core.settings.view'), ['auth_max_login_attempts' => 9]);
    }

    public function test_the_sign_in_throttle_uses_the_stored_value(): void
    {
        app(UpdateSystemSettings::class)->execute($this->editor(), ['auth_max_login_attempts' => 3, 'auth_max_attempts_per_account' => 50, 'auth_max_attempts_per_ip' => 50, 'auth_lockout_seconds' => 60]);
        User::factory()->create(['username' => 'jane']);

        foreach (range(1, 3) as $i) {
            $this->post(route('core.auth.login.store'), ['identifier' => 'jane', 'password' => 'wrong-password-1']);
        }
        $this->post(route('core.auth.login.store'), ['identifier' => 'jane', 'password' => UserFactory::PASSWORD])->assertSessionHasErrors('identifier');
        $this->assertGuest();
    }

    public function test_the_page_shows_sources_and_saves_for_editors_only(): void
    {
        $this->actingAs($this->editor());
        Livewire::test(Index::class)->assertSee('settings')->assertSee('Company record')->assertSee('Environment file')
            ->set('values.auth_max_login_attempts', 7)->call('save')->assertHasNoErrors();
        $this->assertSame('7', DB::table('settings')->where('name', 'auth_max_login_attempts')->value('value'));

        Livewire::test(Index::class)->set('values.auth_lockout_seconds', 1)->call('save')->assertHasErrors('values.auth_lockout_seconds');

        $this->actingAs($this->userWithPermissions('core.settings.view'));
        Livewire::test(Index::class)->assertSee('You can view these settings but not change them')->set('values.auth_max_login_attempts', 40)->call('save');
        $this->assertSame('7', DB::table('settings')->where('name', 'auth_max_login_attempts')->value('value'));
    }

    public function test_the_company_page_explains_instead_of_failing_when_no_company_exists(): void
    {
        $this->actingAs($this->userWithPermissions('org.company.view'));

        $this->get(route('org.company.show'))->assertOk()->assertSee('No company has been set up yet')->assertSee('OrganisationSeeder');
    }
}
