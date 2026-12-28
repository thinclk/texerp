<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\PasswordRules;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Synthetic users for development and testing ONLY. Never part of
 * DatabaseSeeder; run explicitly: php artisan db:seed --class=DemoUserSeeder
 * It refuses to run outside local/testing environments.
 */
class DemoUserSeeder extends Seeder
{
    public const ENVIRONMENTS = ['local', 'testing'];

    /** username => [name, role] */
    private const USERS = [
        'demo.admin' => ['Demo Administrator', 'Administrator'],
        'demo.hr' => ['Demo HR Manager', 'HR Manager'],
        'demo.supervisor' => ['Demo Production Supervisor', 'Production Supervisor'],
        'demo.employee' => ['Demo Employee', 'Employee'],
    ];

    public function run(): void
    {
        if (! app()->environment(self::ENVIRONMENTS)) {
            throw new RuntimeException('DemoUserSeeder only runs in '.implode('/', self::ENVIRONMENTS).' environments (current: '.app()->environment().').');
        }

        $this->call(RoleSeeder::class);

        $password = config('tex.demo_password') ?: PasswordRules::generate(16);
        $created = [];

        foreach (self::USERS as $username => [$name, $roleName]) {
            if (User::query()->where('username', $username)->exists()) {
                continue; // never touch an existing account
            }
            $user = new User(['name' => $name, 'username' => $username, 'email' => $username.'@example.test']);
            $user->password = $password;
            $user->status = UserStatus::Active;
            $user->must_change_password = false;
            $user->save();
            $user->assignRole(Role::findByName($roleName, 'web'));
            $created[] = $username;
        }

        if ($created !== []) {
            $this->command?->info('Created demo users: '.implode(', ', $created));
            if (! config('tex.demo_password')) {
                $this->command?->warn("Generated demo password (shown once): {$password}");
            }
        } else {
            $this->command?->info('Demo users already exist; nothing changed.');
        }
    }
}
