# Testing

- Framework: PHPUnit via `php artisan test`. Config in `phpunit.xml` (MySQL `tex_erp_test`, array cache/session).
- `tests/Unit` — pure logic (e.g. `App\Support\FinancialYear`), no framework boot. `tests/Feature` — HTTP, Livewire, Actions with the database.
- `tests/TestCase.php` calls `withoutVite()` so tests never need built assets.
- Use factories; never production data. Each phase adds tests for its Actions, policies and key pages.
- Run before every commit: `php artisan test` and `vendor/bin/pint --test`.
- On Windows use PHP 8.5: `$env:Path="C:\xampp\php85;"+$env:Path`.
- Because tests use SQLite and production uses MySQL, schema-sensitive features get a MySQL run in CI/staging (Phase 01.11).

## Database for tests (updated Phase 01.02–01.04)
Tests run on **MySQL** in the dedicated database `tex_erp_test` (`phpunit.xml`). Create it once:
`CREATE DATABASE tex_erp_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;` (same credentials as `.env`). `Tests\TestCase` throws if the configured database name does not end in `_test`, because `RefreshDatabase` runs `migrate:fresh`. Never point it at `tex_erp`.
Helpers: `userWithPermissions(...)`, `superAdmin()`. Suites: `Feature/Auth`, `Users`, `Roles` (permissions, escalation, protections), `Seeders`, `Audit`, `Database` (MySQL constraints), `ShellTest`.

## Security regression suite (0.2.1) — `tests/Feature/Security/SecurityHardeningTest.php`
Covers: failed-login fingerprints, the three login throttles, no header bypass of forced password change, Livewire update requests refused for flagged/suspended/de-permissioned accounts (driven over HTTP with a real snapshot), revocation surviving reactivation, own password change over Livewire, verification reset on email change, password byte limit, Action-level validation, last-Super-Administrator guard, and one-time passwords being absent from the snapshot/session/audit log.
Test-process caveats (not production behaviour): the test kernel keeps one app instance, so call `$this->app['auth']->forgetGuards()` after changing a user mid-test, and Livewire memoises "persistent middleware applied for this route" on a singleton (the helper resets it). `Livewire::test()` does not run HTTP middleware; use real requests for middleware behaviour. True parallel (two-connection) concurrency of `LastSuperAdminGuard` is **not** covered by PHPUnit; the locking strategy is documented in code.
Browser verification is manual/scripted outside the suite (see PROGRESS.md); it uses synthetic users on `tex_erp_test` only.

## Organisation tests (`tests/Feature/Organisation`)
`OrganisationSeederTest` (structure, idempotency, preservation, no people, permissions/roles untouched), `OrganisationMastersTest` (create/update/audit, unique codes, hierarchy and cycles, section/department/cost-centre consistency, cross-company, deactivation rules, permissions), `CompanyAndFinancialYearTest` (settings source, validation, accounting freeze, logo, overlap, boundaries, resolver, current/closed), `AccessScopeTest` (all vs restricted-empty, AND combination, enforcement on lists/records/creation, escalation and self-management prevention, user-page tab), `OrganisationUiTest` (pages, permissions, workspace grouping, list features, bulk actions, tree view, timeline). Browser checks were run against `tex_erp_test` with synthetic users only.

## HR milestone verification (0.4.0)
`tests/Feature/HR` (numbering, creation, confirmation, EPF, compensation, banking, transfers, temporary assignments, documents, access scope, masters/seeders, pages). Beyond PHPUnit: a real 8-process x 25-draw run of `NumberingService::next()` against `tex_erp_test` produced 200 unique, contiguous numbers; an authenticated Chrome (Playwright) run on synthetic data in `tex_erp_test` covered the employee list, record tabs, confirmation, EPF registration, HR configuration pages, mobile/tablet widths and light/dark themes.

Attendance tests are in `tests/Feature/Attendance` (synthetic employees only). Note: a test that travels far into the future must reset the clock before a Livewire file upload, because Livewire prunes uploads older than a day by real file time.

## Leave, Overtime, Payroll and Reports
`tests/Feature/Leave`, `tests/Feature/Payroll` (`PayrollTestCase` holds the synthetic month; `PayrollTest` end to end with overtime, leave, advance and contributions; `PayrollScenariosTest` pay types, part periods, history, allocation), `tests/Feature/Reporting`, `tests/Unit/PayrollMathTest`. All rates are test values.

## Concurrency and seeders (0.7.0)
`PayrollConcurrencyTest` commits its data and starts two PHP processes (`tests/Support/finalise_payroll.php`), then rebuilds the test database. It needs `proc_open`. `Tests\TestCase` sets `tex.initial_admin_password` so a developer's `.env` never affects tests. The full suite is slow on MySQL under Windows; run targeted files while iterating.
