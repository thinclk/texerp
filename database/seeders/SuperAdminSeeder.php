<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\UserRules;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Creates the first Super Administrator: admin / Welcome1, to be changed at first sign-in.
 * Does nothing if a Super Administrator already exists, and never resets or promotes an account.
 */
class SuperAdminSeeder extends Seeder
{
    public const NAME = 'Tex Administrator';

    public const USERNAME = 'admin';

    public const EMAIL = 'admin@example.com';

    public const PASSWORD = 'Welcome1';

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

        DB::transaction(function () use ($input, $role) {
            $user = new User(['name' => $input['name'], 'username' => $input['username'], 'email' => $input['email']]);
            $user->password = self::PASSWORD;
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
    }
}
