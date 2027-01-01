# Changelog

## 0.7.0 — HR go-live readiness
- Employee record: optional religion (personal data). `tex_erp` column added by one-off script.
- Employee import from .xlsx or CSV (Employees > ⋯ > Import from Excel): checked first, all or nothing, through the same rules as manual entry. No salary or bank details.
- Schema: columns live in the create migrations; there is no upgrade (alter) migration. A database created from older migrations must be patched by a one-off script after a backup.
- `SuperAdminSeeder` creates `admin` with the fixed password `Welcome1` (owner decision); first sign-in forces a change. Existing accounts are not touched.
- Dashboards: HR overview, Employee Lifecycle, Shifts & Attendance, Leave & Overtime and Payroll revised; setup readiness on HR Configuration; donut, line and list blocks.
- Payroll now **blocks** instead of warning or omitting: undecided statutory contributions or income tax, "apply" without an active rule (or "not applicable" with one), undecided late rule, undecided overtime claims, unapproved manual items. Two new settings must be saved before any slip can be finalised.
- Fixed: generating payroll crashed for an employee without a salary assignment; concurrent finalisation could read a stale loan balance.

## Initial administrator
- `SuperAdminSeeder` creates `admin` / `Welcome1` (password change forced at first sign-in); the `TEX_ADMIN_*` settings are removed.

## 0.6.1 — Human Resources sub-workspaces
- Human Resources expands into **Employee Lifecycle**, **Shifts & Attendance** and **HR Configuration**, each with its own dashboard; the HR page is now a management overview with charts. Leave & Overtime and Payroll are reserved and hidden.
- Workspace registry supports parents, per-workspace figure and chart providers (from any module) and shared breadcrumbs. Page URLs are unchanged.
- A user holding a permission inside an area now sees it even without `hr.dashboard.view`. No migration, permission or role change.

## 0.6.0 — Phase 01.09 Attendance
- HR workspace gains **Attendance**: dashboard, daily attendance, check-ins with CSV import and manual entry, processing with preview, exceptions, corrections, devices with identifier mappings, reports with CSV export, settings.
- New module `Attendance`; raw punches are immutable, processed days are revisioned and can be verified and locked. No physical device connection; an adapter contract only.
- `hr_employee_device_ids` can be tied to a device and ended without losing history. New Working Time Rule option "Deduct unrecorded unpaid breaks" (off).
- New `attendance.*` permissions; no role changed.

## 0.5.0 — Phase 01.08 Shifts, scheduling and holidays
- HR workspace gains **Time & Scheduling**: Shift Types (with breaks), Working Calendars, Holiday Lists (list and calendar views, bulk entry, weekly offs, copy to a new year), Shift Assignments, Shift Roster (week / month, overrides, holiday work, copy) and Working Time Rules; a Work Schedule tab on the employee; schedule figures on the HR dashboard.
- `ScheduleResolver` is the single source of an employee's planned schedule (see docs/SCHEDULING.md). Shift and calendar definitions are versioned by date.
- New permissions (`hr.shift-types`, `working-time-rules`, `working-calendars`, `holiday-lists`, `shift-assignments`, `roster`); no role was changed.
- Two additive migrations (11 tables), `SchedulingSeeder` (no employees, rosters or holidays). Fixed: defaults of generic master forms were never applied to a new record.

## Unreleased — Employee form feedback
- A failed save now raises a warning notification naming the fields to fix; on the employee page it also opens the tab that holds them. Successful saves notify on every record page (the user edit page lost its message on redirect; fixed).
- New employee: a new hire unless **This is an existing employee** is ticked, which reveals category, status, employee number and employee code. Saving returns to the employee list.
- Removed from the employee form for now: confirmation date and expected confirmation date (still calculated for temporary employees), passport number, emergency contact alternative number. The columns and Action inputs remain.
- Contract start/end appear only for employment types with **Has a contract period** (new flag, on for Contract; one additive migration).

## Unreleased — Phase 01.07a HR data population
- 14 active employees entered on the development database through `CreateEmployee` (existing-employee mode), `SaveCompensation`, `SaveBanking` and `LinkEmployeeUser` by a one-off local script kept **outside** the repository (no importer, no legacy tables, no source codes stored). Fresh Tex numbering (`HR-EMP-00001…`, `HR-EMP-T-00001`, employee numbers `001…014`); managers created in dependency order (no transfer history); no events are written for the entry itself.
- EPF: an employee with no EPF record is now shown as **EPF not recorded** (unknown), distinct from an explicitly recorded **Not Registered**. New dashboard figure "EPF status not recorded"; "Non-registered" counts confirmed non-registration only; list filter gained "EPF not recorded"; the create form defaults to "Not recorded yet" and can record a confirmed "Not Registered".
- Tests: the two Organisation seeder tests now use synthetic, test-only administrator credentials (the real validation is unchanged). Full suite passes.

## Unreleased — Filter builder on list pages
- Lists no longer show a row of filter dropdowns. A **Filter** button next to the search box lets you pick a field, a condition (is / is not, on / before / after, contains / equals) and a value; applied filters appear as removable chips ("Clear all" available) and combine with AND. Applies to Employees, Transfers, Temporary Assignments, Employee Documents and every master list (Organisation and HR). Reusable: `Core\Livewire\Concerns\HasFilterBuilder` + `x-ui.filter-button` / `x-ui.filter-chips`; a component only declares `filterFields()`. Everything from the URL is re-validated; fields the viewer may not use (e.g. EPF) are not offered; filters never widen the division/department scope. Employment Confirmations keeps its four tabs and search. Also applied to Users, Roles (which gained a search box), the Activity Log, User Access and Employment Confirmations (tabs kept), so every list page now has the same search box + Filter button. Custom (non-column) text/date fields can supply `apply(Builder, value, op)`.

## 0.4.0 — Phases 01.06 + 01.07 Human Resources
- New HR module and top-level **Human Resources** workspace (dashboard with scope-limited figures and a department × employment-type breakdown; links grouped as Employee Management and HR Configuration).
- HR masters (employment types, salary calculation types, employee grades, salary components, document types) on the generic master pages; `HrSeeder`; configurable numbering series (temporary / permanent employee IDs, EPF numbers) and HR settings (confirmation period, reminder window).
- Employee master: new-hire and existing-employee entry modes, code history, personal/contact/emergency data, device ids, user link, status changes, photograph.
- Lifecycle: explicit confirmation (same record, new permanent code, old code kept and searchable), extension/adjustment with reasons, separate EPF registration with history, effective-dated compensation, encrypted banking details, dated transfers with an idempotent scheduler command `hr:apply-transfers`, temporary assignments, private documents with replacement history, consolidated timeline, Employment Confirmations / Transfers / Assignments / Documents pages.
- Security: reviewed the privilege-escalation paths (restricted administrators cannot create unrestricted accounts, widen scopes or hand out roles beyond their own permissions; regression-tested); every HR Action enforces permission + division/department scope; employee queries are scoped in SQL; sensitive areas have independent permissions and keep values out of component state, audit logs and the timeline.
- Core/Organisation changes: `Workspace` optional `permission`; generic master pages are module-aware (`Masters::register`, `routePrefix`, `workspace`, `route`, `auditPrefix`).
- Config: `tex.hr.*` defaults, extended `tex.audit.redact`, version 0.4.0. Eight additive migrations. 132 new automated tests. The global Activity Log hides `hr.*` events from anyone who cannot see every employee (`hr.audit.view` gate); the shared dialog component no longer raises a JS error (`x-trap.noscroll="true"`, which also restores the focus trap).

## Unreleased — Scope hardening and table names
- Organisation tables renamed to plain names by editing their create migrations (no extra migration).
- Users created by a division/department-restricted administrator inherit that scope; business data without a division is hidden from division-restricted users.

## Unreleased — Settings table and Company page
- New `settings` table (id, name, value) and `Settings` service; System Settings is editable (permission `core.settings.update`) and shows the source of every other value. Sign-in throttle limits read from it.
- Company page shows guidance instead of a 404 when no company exists; the Organisation seeder was run on the local `tex_erp`.
- docs/SETUP_GUIDE.md: what each module is for and the setup order.

## 0.3.0 — Phase 01.05 Organisation Management
- New Organisation module: company (database-backed settings), factory locations, business divisions, operational sections, departments, designations, cost centres, financial years, user access scopes; seeders; permissions `org.*`; audit events; Administration workspace sections Organisation and System Management; generic list/record pages with tree views; Organisation Access tab on users; header/Home/System Settings read company settings from the database; Core audit sentences for Organisation events.

## Unreleased — Workspace navigation
- Sidebar shows workspaces only; new `Workspace` + extended `NavItem`/`NavigationRegistry`; generic landing page `/workspace/{key}` with KPIs, quick actions and grouped sections; Administration workspace; account menu from the registry; workspace components; `Administration` breadcrumb now links to the landing page.

## Unreleased — Users UI
- Users list: row checkboxes with select-all (current page), selection bar with bulk activate/deactivate/suspend (each user goes through `ChangeUserStatus`, so authorisation, audit and the last-Super-Administrator rule still apply); record links underline on hover.
- User page: status badge beside the name, previous/next arrows (list order, newest first), tabs *User Details* and *Settings*, and an ERPNext-style Activity timeline under every tab (visible with `core.audit.view`; "You changed the value of Email from a to b · 4 weeks ago", Show more).
- Removed the standalone Role Permissions page, route and `core.permissions.view` permission (permissions are edited on the role page). New/edit user page now mirrors the user detail layout. Header buttons reordered (New, Actions, ⋯); record count moved into the toolbar; footer has rows-per-page + pager.
- Brand colours now the Bluetex logo blues: indigo #303890 (brand) and periwinkle #8090C0 (accent; brand in dark mode) on white / near-black. Per-row three-dot menus removed; bulk Actions only while rows are selected; always-visible module three-dots menu (Users: columns, refresh).
- List views: no avatars; selection count replaces the header row (no layout shift); bulk Actions menu beside New User; roles list paginated; avatar moved to the Record card on the user page.
- Roles & Permissions moved to its own tab; the freed space holds a compact Record card (last login, created, last updated). Convention for all modules recorded in CLAUDE.md. Breadcrumbs larger and more spaced; user fields editable in place with a top Save button and a "Not Saved" badge (no Edit button).
- `x-ui.icon-button` can render a link; `x-ui.page-header` accepts a `badge` slot.

## 0.2.1 — Security hardening of the access milestone
- Failed-login/lockout audit entries store a keyed fingerprint, never the typed identifier.
- Forced password change no longer has an `X-Livewire` header exemption; Livewire persistent middleware now also covers session currency and `AuthenticateSession`.
- Revocation (`sessions_revoked_at`, new incremental migration) survives reactivation; applied on suspend/deactivate, administrator reset, forced change, own password change and token reset. Production session driver is `database`.
- Login throttling per identifier+IP, per identifier and per IP.
- One-time temporary passwords are no longer part of serialised Livewire state; `dontFlash` extended.
- Email change clears verification; recovery requires a verified, active address (still disabled).
- Passwords over 72 bytes rejected. `CreateUser`, `UpdateUser`, `CreateRole`, `UpdateRole`, `SyncUserRoles`, `SyncRolePermissions` validate input themselves.
- `LastSuperAdminGuard` now locks every Super Administrator row, including the one leaving.
- Fixed (found in browser verification): changing your own password over Livewire signed you out on the next page load; page-level horizontal overflow on narrow screens caused by `sr-only` cells outside the table wrapper.

## 0.2.0 — Phases 01.02–01.04 Shell, authentication, users, roles and permissions
- Application shell (collapsible sidebar, header, breadcrumbs, toasts, light/dark/system theme) and reusable Blade component set; navigation registry.
- Session authentication by username or email, rate limiting, forced first-login password change, administrator-assisted reset, optional email reset (off by default), password change, profile picture.
- Users (list/create/edit/view/activate/deactivate/suspend/roles/reset password), roles and permission matrix, role-permission overview, read-only system settings.
- Spatie permissions with `module.resource.ability` catalogue; privilege-escalation and last-Super-Administrator protections.
- Append-only audit log with redaction and Activity Log page.
- Seeders: permissions, roles, initial Super Administrator, demo users (local/testing only).
- Schema: user columns and role description/protected flag live in the create migrations; new `audit_logs` and Spatie tables.
- Welcome page replaced by the authenticated Home workspace. Tests now run on a dedicated MySQL database (`tex_erp_test`).

## 0.1.0 — Phase 01.01 Project initialisation
- Laravel 13 application created; Livewire 4, Spatie Laravel Permission (installed, not yet configured).
- Tex defaults in `config/tex.php`; time zone Asia/Colombo; MySQL InnoDB/utf8mb4 defaults.
- Tailwind 4 design tokens, light/dark theme, shared layout, welcome page.
- Module directory skeleton with READMEs; documentation set; Docker + compose + Coolify notes.
- `App\Support\FinancialYear` helper; initial tests.
