<?php

namespace Tests\Feature\Database;

use App\Models\User;
use App\Modules\Core\Models\AuditLog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Database-specific behaviour that SQLite would not prove. Runs against the dedicated MySQL test database. */
class MySqlIntegrationTest extends TestCase
{
    public function test_tests_run_on_mysql_in_a_dedicated_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->assertNotSame('tex_erp', DB::connection()->getDatabaseName());
    }

    public function test_users_table_uses_innodb_and_utf8mb4(): void
    {
        $row = DB::selectOne('select ENGINE as e, TABLE_COLLATION as c from information_schema.TABLES where TABLE_SCHEMA = database() and TABLE_NAME = ?', ['users']);
        $this->assertSame('InnoDB', $row->e);
        $this->assertStringStartsWith('utf8mb4', $row->c);
    }

    public function test_username_uniqueness_is_enforced_by_the_database(): void
    {
        User::factory()->create(['username' => 'dupe']);

        $this->expectException(QueryException::class);
        DB::table('users')->insert(['name' => 'x', 'username' => 'dupe', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_username_comparison_is_case_insensitive_in_mysql(): void
    {
        User::factory()->create(['username' => 'dupe']);

        $this->expectException(QueryException::class);
        DB::table('users')->insert(['name' => 'x', 'username' => 'DUPE', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_email_is_unique_but_many_users_may_have_no_email(): void
    {
        User::factory()->withoutEmail()->count(3)->create();
        $this->assertSame(3, User::whereNull('email')->count());

        User::factory()->create(['email' => 'a@example.test']);
        $this->expectException(QueryException::class);
        User::factory()->create(['email' => 'a@example.test']);
    }

    public function test_audit_rows_survive_actor_deletion_with_the_actor_cleared(): void
    {
        $actor = User::factory()->create();
        $log = AuditLog::create(['user_id' => $actor->id, 'event' => 'x.y']);

        $actor->delete();

        $this->assertNull($log->fresh()->user_id);
    }

    public function test_audit_log_requires_an_existing_actor(): void
    {
        $this->expectException(QueryException::class);
        AuditLog::create(['user_id' => 999999, 'event' => 'x.y']);
    }

    public function test_status_defaults_to_active(): void
    {
        DB::table('users')->insert(['name' => 'x', 'username' => 'plain', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame('active', DB::table('users')->where('username', 'plain')->value('status'));
    }
}
