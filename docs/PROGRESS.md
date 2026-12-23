# Progress

## Phase 01.01 — Project initialisation: COMPLETE (awaiting approval)
Done: Laravel scaffold, packages, structure, config, welcome page, Docker files, docs, Git, tests, asset build.
Not verified: database connectivity (no credentials for local MySQL/MariaDB; commands in DEPLOYMENT.md), standard migrations not yet run, Docker build (Docker not installed), JS behaviour in a real browser.

## Phase 01.02 + 01.03 + 01.04 — Shell, authentication, users, roles and permissions: COMPLETE (awaiting approval)
Done: application shell and design components; session auth (username or email, throttling, forced change, admin-assisted reset); user management; roles and permission matrix; audit log; preferences (theme, locale, profile picture); seeders; docs; 107 automated tests on a dedicated MySQL database.
Verified: migrations run on `tex_erp`; RoleSeeder run; login page rendered in headless Edge (desktop + mobile widths); asset build.
Not verified: email password recovery (mail delivery not configured; feature flag off); authenticated pages in a real browser (covered by feature tests only); `SuperAdminSeeder` not yet run on `tex_erp` (needs `TEX_ADMIN_*` in `.env`).

## Phase 01.05 Organisation Management: COMPLETE (awaiting approval)
See docs/ORGANISATION.md. 225 automated tests (1,094 assertions) on MySQL; Pint clean; production build OK; 40 scripted browser checks on desktop and mobile (3 reported failures were upper-case CSS headings in the check, not defects). New migrations were applied to the local `tex_erp` (additive only); the OrganisationSeeder has NOT been run on `tex_erp`: run `php artisan db:seed --class=OrganisationSeeder`.
Not done / limits: see ORGANISATION.md (single company, scopes not yet consumed by business modules, no posting locks).

## Security hardening pass (0.2.1): COMPLETE (awaiting approval)
Done: see CHANGELOG 0.2.1 and DECISIONS D-025..D-032. 142 automated tests (586 assertions) on MySQL `tex_erp_test`; Pint clean; production build OK.
Browser-verified (headless Edge, scripted, synthetic users on `tex_erp_test` only): 45 checks, all passing — seeding and idempotency, login, forced password change, home, user create/edit, one-time temporary password, role create and permission matrix, status change and revocation, administrator reset, restricted-user 403s and hidden controls, profile, appearance (light/dark), activity log, mobile layout and drawer, logout.
Not verified: true concurrent execution of the Super Administrator guard; email recovery and verification (not implemented, flag off); real mail; other browsers; the user's own `tex_erp` administrator sign-in (the owner holds that password and it was deliberately not used).
Remaining limitations: English only; System Settings read-only; no division/department or field-level restrictions yet; no two-factor authentication; login lockout can be triggered against a named account for one window; sessions issued in the same second as a revocation are not distinguishable; with the `file` session driver stored sessions cannot be deleted (the timestamp check still blocks them).

## Navigation restructure (workspaces): COMPLETE (awaiting approval)
Sidebar now lists only workspaces (Home, Administration); Administration landing page with Access Management (Users, Roles) and System Management (Activity Log, System Settings), permission-checked KPI cards and a New User shortcut; account items moved to the profile dropdown; reusable workspace components and registry; 153 tests; browser-checked (sidebar, landing, active highlight, account menu, light/dark, mobile drawer).
Note: the spec listed a "Role Permissions" link, but that page was removed earlier at the owner's request (permissions are edited on each role's page), so no such link exists. Human Resources etc. are not implemented and have no routes.

## Pending
- Owner: after first successful sign-in, remove `TEX_ADMIN_PASSWORD` from `.env`.
- Phase 01.05 Organisation (companies, divisions, departments) onwards per roadmap; not started.

## Assumptions
- Single-company, LKR, Asia/Colombo; PHP 8.5 local / 8.4 Docker; MySQL 8 target.
