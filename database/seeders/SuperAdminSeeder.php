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
 * Creates the FIRST Super Administrator from TEX_ADMIN_* settings.
 *
 *  - does nothing if a Super Administrator already exists (safe to re-run);
 *  - never resets an existing password and never promotes an existing account;
 *  - refuses weak passwords; error messages name variables, never values.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $roleName = config('tex.super_admin_role');
        $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first()
            ?? throw new RuntimeException("The \"{$roleName}\" role is missing. Run the RoleSeeder first (php artisan db:seed).");

        if (User::query()->role($roleName)->exists()) {
            $this->info('A Super Administrator already exists; nothing to do.');

            return;
        }

        $input = UserRules::normalise([
            'name' => (string) config('tex.admin.name'),
            'username' => (string) config('tex.admin.username'),
            'email' => config('tex.admin.email'),
        ]);
        $password = (string) config('tex.admin.password');

        $validator = Validator::make(
            $input + ['password' => $password],
            [
                'name' => UserRules::name(),
                'username' => UserRules::username(),
                'email' => UserRules::email(),
                'password' => ['required', 'string', PasswordRules::strict()],
            ],
            ['password.required' => 'TEX_ADMIN_PASSWORD is not set.'],
            ['name' => 'TEX_ADMIN_NAME', 'username' => 'TEX_ADMIN_USERNAME', 'email' => 'TEX_ADMIN_EMAIL', 'password' => 'TEX_ADMIN_PASSWORD'],
        );

        if ($validator->fails()) {
            // A taken username/email means an unrelated account exists: never promote it silently.
            throw new RuntimeException(
                "Cannot create the initial administrator:\n - ".implode("\n - ", $validator->errors()->all())
                ."\nFix the TEX_ADMIN_* settings in .env (password: 12+ characters with upper/lower case, a number and a symbol) and run: php artisan db:seed --class=SuperAdminSeeder"
            );
        }

        DB::transaction(function () use ($input, $password, $role) {
            $user = new User(['name' => $input['name'], 'username' => $input['username'], 'email' => $input['email']]);
            $user->password = $password;
            $user->status = UserStatus::Active;
            $user->must_change_password = (bool) config('tex.admin.must_change_password');
            $user->save();
            $user->assignRole($role);

            app(AuditLogger::class)->record('user.created', $user, null, [
                'username' => $user->username,
                'roles' => [$role->name],
                'source' => 'SuperAdminSeeder',
            ], null);
        });

        $this->info('Initial Super Administrator "'.$input['username'].'" created. Remove TEX_ADMIN_PASSWORD from .env now.');
    }

    private function info(string $message): void
    {
        $this->command?->info($message);
    }
}
