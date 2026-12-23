# Changelog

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
