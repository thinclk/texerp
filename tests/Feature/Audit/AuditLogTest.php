<?php

namespace Tests\Feature\Audit;

use App\Models\User;
use App\Modules\Core\Actions\Users\CreateUser;
use App\Modules\Core\Actions\Users\ResetUserPassword;
use App\Modules\Core\Livewire\Audit\Index;
use App\Modules\Core\Livewire\Users\Show;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Services\AuditLogger;
use Database\Factories\UserFactory;
use Livewire\Livewire;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    public function test_user_creation_is_recorded_with_the_actor(): void
    {
        $admin = $this->userWithPermissions('core.users.create');

        $user = app(CreateUser::class)->execute($admin, ['name' => 'N', 'username' => 'nina', 'email' => 'n@example.test', 'password' => 'Secret-Passw0rd'], []);

        $log = AuditLog::where('event', 'user.created')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('User', $log->entity_type);
        $this->assertSame((string) $user->id, $log->entity_id);
        $this->assertSame('nina', $log->new_values['username']);
    }

    public function test_secrets_are_never_stored(): void
    {
        $admin = $this->userWithPermissions('core.users.create', 'core.users.reset-password');
        $user = app(CreateUser::class)->execute($admin, ['name' => 'N', 'username' => 'nina', 'password' => 'Secret-Passw0rd'], []);
        $temp = app(ResetUserPassword::class)->execute($admin, $user);

        $dump = AuditLog::all()->toJson();
        $this->assertStringNotContainsString('Secret-Passw0rd', $dump);
        $this->assertStringNotContainsString($temp, $dump);
        $this->assertStringNotContainsString($user->fresh()->password, $dump);
        $this->assertStringNotContainsString($user->fresh()->remember_token, $dump);
    }

    public function test_redaction_hides_sensitive_keys_recursively(): void
    {
        $log = app(AuditLogger::class)->record('test.event', null, ['password' => 'x', 'name' => 'ok'], [
            'nested' => ['API_KEY' => 'abc', 'reset_token' => 't', 'fine' => 1],
            'remember_token' => 'r', 'Password_Hash' => 'h', 'session_secret' => 's',
        ], null);

        $this->assertSame(['password' => '[redacted]', 'name' => 'ok'], $log->old_values);
        $this->assertSame('[redacted]', $log->new_values['nested']['API_KEY']);
        $this->assertSame('[redacted]', $log->new_values['nested']['reset_token']);
        $this->assertSame(1, $log->new_values['nested']['fine']);
        $this->assertSame('[redacted]', $log->new_values['remember_token']);
        $this->assertSame('[redacted]', $log->new_values['Password_Hash']);
        $this->assertSame('[redacted]', $log->new_values['session_secret']);
    }

    public function test_login_events_are_recorded_and_failed_logins_never_store_the_password(): void
    {
        $user = User::factory()->create(['username' => 'jane']);

        $this->post(route('core.auth.login.store'), ['identifier' => 'jane', 'password' => 'Wrong-Guess-123'])->assertSessionHasErrors();
        $this->post(route('core.auth.login.store'), ['identifier' => 'jane', 'password' => UserFactory::PASSWORD]);

        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login_failed', 'entity_label' => 'jane']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login', 'user_id' => $user->id]);
        $this->assertStringNotContainsString('Wrong-Guess-123', AuditLog::all()->toJson());
    }

    public function test_a_password_typed_into_the_username_box_is_not_logged(): void
    {
        $this->post(route('core.auth.login.store'), ['identifier' => 'My Secret Pass phrase!', 'password' => 'x']);

        $log = AuditLog::where('event', 'auth.login_failed')->firstOrFail();
        $this->assertStringNotContainsString('Secret', json_encode($log->toArray()));
    }

    public function test_entries_are_immutable(): void
    {
        $log = app(AuditLogger::class)->record('test.event');

        try {
            $log->update(['event' => 'tampered']);
            $this->fail('update must be refused');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }
        try {
            $log->delete();
            $this->fail('delete must be refused');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('test.event', $log->fresh()->event);
    }

    public function test_activity_log_page_is_permission_protected(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/activity-log')->assertForbidden();
        Livewire::test(Index::class)->assertForbidden();

        $this->actingAs($this->userWithPermissions('core.audit.view'))->get('/admin/activity-log')->assertOk();
    }

    public function test_activity_log_can_be_searched_and_filtered_and_shows_details(): void
    {
        $viewer = $this->userWithPermissions('core.audit.view');
        app(AuditLogger::class)->record('user.created', null, null, ['username' => 'alpha'], $viewer, 'alpha');
        app(AuditLogger::class)->record('role.created', null, null, ['name' => 'Night'], $viewer, 'Night');
        $this->actingAs($viewer);

        Livewire::test(Index::class)
            ->assertSee('alpha')->assertSee('Night')
            ->set('event', 'role.created')->assertSee('Night')->assertDontSee('alpha')
            ->set('event', '')->set('search', 'alpha')->assertSee('alpha')->assertDontSee('Night')
            ->call('view', AuditLog::where('entity_label', 'alpha')->value('id'))->assertSee('Event details');
    }

    public function test_user_page_shows_account_activity_to_those_allowed(): void
    {
        $viewer = $this->userWithPermissions('core.users.view', 'core.audit.view');
        $target = User::factory()->create();
        app(AuditLogger::class)->record('user.updated', $target, ['name' => 'a'], ['name' => 'b'], $viewer);
        $this->actingAs($viewer);

        Livewire::test(Show::class, ['user' => $target])->set('tab', 'activity')->assertSee('user.updated');
    }
}
