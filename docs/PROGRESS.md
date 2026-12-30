# Progress

## 0.7.0 — HR go-live readiness (30 December 2026): awaiting approval
Leave (01.10), Overtime (01.11), Payroll (01.12) and central Reports are built; this pass completed the dashboards, administrator security and payroll blockers. **Not ready for live payroll**: see docs/HR_GO_LIVE_READINESS.md, which also lists the test evidence. The sections below are history; where they differ, the readiness document is current (notably the `tex_erp` employee counts).

Last updated: 2026-12-25. Test status: 409 automated tests on MySQL `tex_erp_test`, Pint clean, production build OK. The owner has not yet formally approved Phases 01.02–01.08.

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

## Phases 01.06 + 01.07 — HR master data and Employee Management: COMPLETE (awaiting approval), version 0.4.0
See docs/HR.md. HR workspace (one sidebar entry, dashboard + grouped links), five configurable HR masters, three numbering series, HR settings, employee master with code history, confirmation lifecycle, EPF registration, compensation, banking, transfers (with scheduled application), temporary assignments, private documents, history timeline, optional user link. Security prerequisite reviewed: no new escalation path found (see CHANGELOG 0.4.0); the generic master pages, `Workspace` permission and per-employee scope enforcement were extended.
Status on `tex_erp`: the eight `2026_12_24_2000xx`–`2007xx` HR migrations were run (additive `migrate`), `PermissionSeeder` and `HrSeeder` executed (9 employment types, 7 salary calculation types, 5 salary components, 9 document types, 3 numbering series). **No employee, pay, EPF, bank or personal data exists or was seeded.** HR permissions exist but are granted to no role: assign them on the Roles page (Super Administrators already have access).

## Phase 01.07a — HR data population: COMPLETE (awaiting approval)
`tex_erp` now holds the 14 Active employees of the legacy export (13 permanent, 1 temporary; Knit 7, Garment 3, Shared 4), with 13 opening compensation assignments (effective 1 Jan 2027, owner-confirmed), 12 banking records (encrypted), 2 user links and 7 reporting relationships. Backup taken first (outside the repo). Numbering counters: permanent next 14, temporary next 2, EPF next 1. EPF numbers, photographs and several personal fields still need manual entry. No real data is in Git, logs, the audit log or the timeline.

## Pending
- Owner: complete the manual follow-ups listed in the 01.07a completion report (EPF numbers, one salary, one NIC, photographs, an unmatched user link, pay-basis check for the part-time employee).
- Owner: grant the `hr.*` permissions to roles, create the real employee grades, set the real numbering counters (HR → Numbering Series) and then enter employees (docs/HR.md §11).
- Owner: ensure `php artisan schedule:run` runs every minute in production so future-dated transfers apply.
- Owner: remove the `TEX_ADMIN_PASSWORD` line's value from `.env` (it is still set; it is no longer used because a Super Administrator exists).
- Owner: sign in as the administrator and walk through the new screens (checklist in the Phase 01.05 report).
- Owner approval of Phases 01.02–01.07 before any further module (Attendance, Leave, Payroll …) begins.

## Assumptions
- Single company, LKR, Asia/Colombo; PHP 8.5 local / 8.4 Docker; MySQL 8 target.

## Phase 01.08 — Shifts, scheduling and holidays: COMPLETE (awaiting approval), version 0.5.0
See docs/SCHEDULING.md. Status on `tex_erp` (2026-12-25): the contract-period migration and the two scheduling migrations were run (additive), `PermissionSeeder` and `SchedulingSeeder` executed (3 shifts, 3 working-time rules, 6 daytime breaks, the standard calendar). **No holidays, shift assignments or rosters were entered.** The new permissions are granted to no role.
Browser check (Chrome, synthetic data on `tex_erp_test`): dashboard, shift types and breaks, working time rules, calendar, holiday calendar, assignment, week and month roster, single-day override, employee Work Schedule, dark mode and four phone-width pages; no console or server errors. Not checked in the browser: bulk roster scheduling and copy dialogs (covered by component tests), other browsers, the owner's own account.

## HR sub-workspaces (0.6.1): awaiting approval
Navigation restructuring alongside Phase 01.09: see ARCHITECTURE.md "Navigation". No schema, permission or data change.

## Phase 01.09 — Attendance: awaiting approval, version 0.6.0
See docs/ATTENDANCE.md. Four additive migrations, run on `tex_erp` with `PermissionSeeder` (2026-12-25). No check-ins, devices or identifiers were created anywhere except test data. New `attendance.*` permissions are granted to no role.
