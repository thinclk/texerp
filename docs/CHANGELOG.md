# Changelog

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
