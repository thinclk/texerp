# Seeders

| Seeder | Purpose | Safe in production? |
|---|---|---|
| `PermissionSeeder` | Creates catalog permissions. Additive only; never deletes custom permissions or changes who holds what. | Yes |
| `RoleSeeder` | Calls PermissionSeeder; creates the 13 standard roles. Default permissions only when a role is *newly created* (Administrator gets `core.*`). Never resets customised roles. | Yes |
| `SuperAdminSeeder` | Creates the first Super Administrator (no password in the repository). | Yes |
| `DatabaseSeeder` | PermissionSeeder → RoleSeeder → SuperAdminSeeder. | Yes |
| `DemoUserSeeder` | Four synthetic users (`demo.admin`, `demo.hr`, `demo.supervisor`, `demo.employee`). **Explicit only**; refuses to run unless `APP_ENV` is `local` or `testing`. | **No** |

## First administrator
`php artisan db:seed` (or `php artisan db:seed --class=SuperAdminSeeder`) creates username `admin`, email `admin@example.com`. The password is `TEX_ADMIN_PASSWORD` if set (at least 12 characters with mixed case, number and symbol), otherwise a random one **printed once**; in a container, read it from the seed output. A change is forced at first sign-in. Remove the variable afterwards. With a cached configuration, set it before `php artisan config:cache`.

Behaviour: does nothing if any Super Administrator already exists; never resets an existing password; never promotes an existing account (a taken username/email aborts with an error).

## Commands
```
php artisan db:seed                                   # foundation (+ first administrator)
php artisan db:seed --class=RoleSeeder                # permissions + roles only
php artisan db:seed --class=DemoUserSeeder            # local/testing only; prints a generated password once unless TEX_DEMO_PASSWORD is set
```

## HrSeeder (Phase 01.06)
`php artisan db:seed --class=HrSeeder` (also called by `DatabaseSeeder` after the Organisation seeder). Creates only what is missing, by stable code, and never updates, reactivates or deletes: 9 employment types, 7 salary calculation types, 5 salary components (Basic Salary flagged `is_basic`; all earnings), 9 document types, and the three numbering series of the active company (counters start at 1). **No grades, employees, pay, EPF numbers, bank accounts or personal details are seeded.** Safe to run repeatedly (tested). `PermissionSeeder` adds the `hr.*` permissions without granting them.

## SchedulingSeeder
After `OrganisationSeeder`: `php artisan db:seed --class=SchedulingSeeder`. Creates only missing shifts (General, Day, Night), one working-time rule each, the daytime paid breaks and the `STANDARD` Monday–Saturday calendar. Never changes an existing record; seeds no holidays, assignments, rosters or attendance. Run `PermissionSeeder` as well after upgrading.

Attendance (01.09) adds no seeder. `PermissionSeeder` creates its permissions; settings have safe defaults (self-approval off, data completeness unset, 60 s duplicate window). No devices, identifiers, check-ins or attendance are ever seeded.

## LeaveSeeder
`php artisan db:seed --class=LeaveSeeder` (part of `DatabaseSeeder`). Creates missing leave type names only: Annual, Casual, Sick, Maternity, No-Pay (unpaid, no balance). No entitlement and no other pay treatment. Overtime and payroll have no seeder: rules, rates and settings are company decisions. Run `PermissionSeeder` after upgrading.
