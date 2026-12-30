<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Foundational seeders only (safe in every environment):
 * permissions -> roles -> initial Super Administrator.
 * Demo users are NEVER seeded here; run DemoUserSeeder explicitly in dev.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            SuperAdminSeeder::class,
            OrganisationSeeder::class,
            HrSeeder::class,
            SchedulingSeeder::class,
            LeaveSeeder::class,
        ]);
    }
}
