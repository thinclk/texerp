<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\PasswordRules;
use App\Modules\Core\Support\UserRules;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Creates the FIRST Super Administrator. No password is written in the repository:
 *
 *  - TEX_ADMIN_PASSWORD supplies it (it must meet the strict policy), otherwise
 *    a random one is generated and printed once on the console;
 *  - either way it must be changed at first sign-in;
 *  - does nothing if a Super Administrator already exists (safe to re-run),
 *    and never resets a password or promotes an existing account.
 */
class SuperAdminSeeder extends Seeder
{
    public const NAME = 'Tex Administrator';

    public const USERNAME = 'admin';

    public const EMAIL = 'admin@example.com';

    public function run(): void
    {
        $roleName = config('tex.super_admin_role');
        $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first()
            ?? throw new RuntimeException("The \"{$roleName}\" role is missing. Run the RoleSeeder first (php artisan db:seed).");

        if (User::query()->role($roleName)->exists()) {
            $this->command?->info('A Super Administrator already exists; nothing to do.');

            return;
        }

        $input = ['name' => self::NAME, 'username' => self::USERNAME, 'email' => self::EMAIL];
        $validator = Validator::make($input, [
            'name' => UserRules::name(),
            'username' => UserRules::username(),
            'email' => UserRules::email(),
        ]);

        if ($validator->fails()) {
            // A taken username/email means an unrelated account exists: never promote it silently.
            throw new RuntimeException(
                "Cannot create the initial administrator:\n - ".implode("\n - ", $validator->errors()->all())
            );
        }

        [$password, $generated] = $this->password();

        DB::transaction(function () use ($input, $role, $password) {
            $user = new User(['name' => $input['name'], 'username' => $input['username'], 'email' => $input['email']]);
            $user->password = $password;
            $user->status = UserStatus::Active;
            $user->must_change_password = true;
            $user->save();
            $user->assignRole($role);

            app(AuditLogger::class)->record('user.created', $user, null, [
                'username' => $user->username,
                'roles' => [$role->name],
                'source' => 'SuperAdminSeeder',
            ], null);
        });

        $this->command?->info('Initial Super Administrator "'.$input['username'].'" created. The password must be changed at first sign-in.');
        if ($generated) {
            $this->command?->warn('One-time password (shown only now, store it safely): '.$password);
        }
    }

    /** @return array{0: string, 1: bool} the password and whether it was generated here */
    private function password(): array
    {
        $supplied = (string) config('tex.initial_admin_password');

        if ($supplied !== '') {
            if (Validator::make(['password' => $supplied], ['password' => PasswordRules::strict()])->fails()) {
                throw new RuntimeException('TEX_ADMIN_PASSWORD is too weak: use at least 12 characters with upper and lower case letters, a number and a symbol.');
            }

            return [$supplied, false];
        }

        // Without a console nobody could ever read a generated password.
        if ($this->command === null) {
            throw new RuntimeException('Set TEX_ADMIN_PASSWORD, or run the seeder with php artisan db:seed to receive a generated password.');
        }

        return [PasswordRules::generate(18).'!'.random_int(0, 9), true];
    }
}
