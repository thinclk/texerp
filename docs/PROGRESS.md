# Progress

Last updated: 2026-12-24. Test status: 238 automated tests on MySQL `tex_erp_test`, Pint clean, production build OK. Nothing below has been pushed; the owner has not yet approved Phases 01.02–01.05 formally.

## Phase 01.01 — Project initialisation: COMPLETE
Laravel scaffold, packages, module skeleton, config, Docker files, docs. Docker build not verified (Docker not installed; out of scope for now).

## Phases 01.02–01.04 — Shell, authentication, users, roles and permissions: COMPLETE (awaiting approval)
Application shell and design components; sign-in by username or email with throttling, forced first-login password change and administrator-assisted reset; user, role and permission management; append-only audit log; preferences; seeders.
Status on the local database `tex_erp` (checked 2026-12-24): migrations all run; roles and permissions seeded; the initial Super Administrator (`admin`) **exists, is active, has signed in and has already changed the initial password**.
Email password recovery is **disabled** (`TEX_EMAIL_RECOVERY=false`) and stays so until mail delivery and email verification are implemented and verified.

## Security hardening pass (0.2.1): COMPLETE (awaiting approval)
See CHANGELOG 0.2.1 and DECISIONS D-025..D-032. Fingerprinted failed-login audit, no header-based exemptions, revocation that survives reactivation, three login throttles, one-time passwords kept out of Livewire state, email-change verification reset, 72-byte password ceiling, Action-level validation, Super Administrator guard with row locks.
Not verified: truly concurrent execution of the Super Administrator guard; real mail; browsers other than Edge.

## Workspace navigation: COMPLETE (awaiting approval)
Sidebar lists workspaces only (Home, Administration); landing pages with permission-checked KPIs, shortcuts and grouped sections; account items in the profile menu. The standalone "Role Permissions" page was removed at the owner's request; permissions are edited on each role's page. Human Resources and later workspaces are not implemented and have no routes.

## Phase 01.05 — Organisation Management: COMPLETE (awaiting approval)
See docs/ORGANISATION.md and docs/SETUP_GUIDE.md. Company (database-backed settings), locations, business divisions, operational sections, departments, designations, cost centres, financial years, user access scopes, `settings` table.
Status on `tex_erp` (checked 2026-12-24): Organisation migrations run; **OrganisationSeeder executed** (1 company, 1 location, 3 divisions, 5 sections, 17 departments, 16 designations, 6 cost centres, 1 financial year); `org.*` and `core.settings.update` permissions seeded (no existing role was changed, so grant them on the Roles page).
Scope rules reviewed after the milestone: a restricted administrator's new users inherit the creator's restrictions; business data with no division is hidden from division-restricted users (only Organisation structure may be company-wide).
Browser verification used synthetic accounts on `tex_erp_test`. The new screens have **not** yet been checked while signed in as the owner's real administrator account.

## Pending
- Owner: remove the `TEX_ADMIN_PASSWORD` line's value from `.env` (it is still set; it is no longer used because a Super Administrator exists).
- Owner: sign in as the administrator and walk through the new screens (checklist in the Phase 01.05 report).
- Owner approval of Phases 01.02–01.05 before Employee Master / HR work begins (not started).

## Assumptions
- Single company, LKR, Asia/Colombo; PHP 8.5 local / 8.4 Docker; MySQL 8 target.
