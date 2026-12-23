# Decisions

| ID | Decision | Reason |
|---|---|---|
| D-001 | Laravel 13, PHP ≥ 8.4, Livewire 4, Tailwind 4, Vite 8 | Matches the reference project's supported stack (Laravel 13, PHP 8.4/8.5, Tailwind 4, Vite 8); current packages. |
| D-002 | Livewire's bundled Alpine; no separate `alpinejs` package | One Alpine instance, avoids double-init. |
| D-003 | Business code in `app/Modules/*`; no top-level `Actions/Services/Contracts/Enums/Events/Listeners/Jobs/Policies` | Avoids duplication and unclear ownership. |
| D-004 | PHPUnit (Laravel default), not Pest | Fewer dependencies. |
| D-005 | Single migration history in `database/migrations`, module-prefixed table names | Ordered, conventional; ownership by prefix. |
| D-006 | File session/cache for now | Foundation boots without DB; revisit in 01.03. |
| D-007 | Company, currency, financial year: `config/tex.php` env defaults now → DB settings later | Requirement: must become configurable. |
| D-008 | Single Docker image (Nginx + PHP-FPM via supervisord) plus compose with MySQL | Simplest for Coolify; queue/scheduler workers added when needed. |
| D-009 | System font stack, no external font CDN | Offline/LAN friendly, privacy. |
| D-010 | Docker runtime PHP 8.4; local PHP 8.5 | 8.4 is the reference's production runtime; code is compatible with both. |
| D-011 | `.npmrc` `ignore-scripts=true` retained from skeleton/reference | Supply-chain safety. |
| D-012 | Skeleton `AGENTS.md`/`CLAUDE.md` (Laravel Boost bootstrap) replaced; Boost not installed | Avoid unnecessary packages. |
| D-013 | Usernames never contain `@`; login identifier containing `@` is an email | Makes login identities unambiguous by construction. |
| D-014 | Super Administrator is a protected role holding permissions implicitly via `Gate::before`; its checks live in Actions, not only Policies | Policies are bypassed for it, so invariants (last admin, self-changes, protected role) must be enforced in Actions. |
| D-015 | Gate "before" deny rules registered ahead of Spatie's so inactive / must-change-password accounts are denied everything | First non-null Gate result wins. |
| D-016 | Admins may manage only roles/users within their own permission set (`PrivilegeGuard`) | Prevents privilege escalation without a numeric role hierarchy. |
| D-017 | Role defaults applied only on first creation; seeders never delete or reset | Preserves administrator customisation. |
| D-018 | Email password recovery behind `TEX_EMAIL_RECOVERY` (default off); administrator-assisted reset is the supported path | Mail delivery is unverified; do not claim it works. |
| D-019 | Audit log is append-only (model refuses update/delete). Failed-login events store only a keyed fingerprint of the typed identifier (superseded wording: it used to store "well-formed" identifiers, which could be passwords) | No secrets or mistyped passwords in the trail; fingerprints still correlate attacks. |
| D-020 | Avatars re-encoded to JPEG on the private disk, served by an authenticated route | Strips payloads/metadata; never publicly linkable. |
| D-021 | Tests run on dedicated MySQL `tex_erp_test`; `TestCase` refuses any DB not ending `_test` | RefreshDatabase wipes data; also proves MySQL-specific behaviour. |
| D-022 | System Settings page is read-only; no `core.settings.update` permission until a settings store exists | Permissions must come from implemented capabilities. |
| D-023 | Frontend-independent backend: logic in Actions/Services, shared validation classes, Sanctum-compatible identities, `/api/v1` + API Resources later, no API built yet | A React/Next.js or mobile frontend may replace or join Blade/Livewire. |
| D-024 | Phase 01.02–01.04 schema edits folded into the original create migrations; local `tex_erp` rebuilt with `migrate:fresh` (owner-approved, no data) | Project just started; keeps one clean migration per table. Does not apply once a shared database exists. |
| D-025 | Security-hardening pass: no header-based exemptions in access middleware; Livewire persistent middleware = active, session-current, AuthenticateSession, password-changed, locale (+ Livewire's own Authorize) | A client controls its headers; Livewire updates must re-apply every account-state check. |
| D-026 | Access revocation is `users.sessions_revoked_at` (driver-independent) + remember-token rotation + deletion of stored sessions on the `database` driver; sessions carry an issue stamp (`tex.session_issued_at`); production uses `SESSION_DRIVER=database` | Deleting sessions alone cannot work with the file driver and would let old sessions revive on reactivation. |
| D-027 | Login is throttled three ways: identifier+IP, identifier alone, IP alone (unknown identifiers throttled identically) | A distributed attack on one account or one source spraying many accounts is no longer limited only by the pair counter. |
| D-028 | One-time passwords are held in a protected (non-serialised) component property, with a locked public boolean marking that the dialog is open | Public/locked Livewire state is sent to the browser and posted back on every request; protected state lives for one request. |
| D-029 | An email change clears `email_verified_at` (model-level); recovery only targets verified, active addresses; recovery stays off | An address someone typed in proves nothing about its owner. |
| D-030 | Passwords are rejected above 72 bytes (`PolicyPassword`) rather than silently truncated by bcrypt | Prevents two different long passwords from sharing a hash. |
| D-031 | Actions validate and authorise internally (UserRules, PasswordRules, RoleRules); `LastSuperAdminGuard` locks every Super Administrator row (join, current read) | Future API/import callers get identical guarantees; concurrent demotions serialise. |
| D-032 | From now on schema changes are new incremental migrations; no `migrate:fresh/reset` on `tex_erp` (the consolidated initial migrations are accepted) | Owner instruction after the milestone review. |
| D-033 | Organisation masters are plain database tables with a generic list/record UI described by small `Masters\*Master` classes; business rules stay in Save actions | Seven near-identical masters without seven copies of the UI; rules remain reusable by a future API. |
| D-034 | `CompanySettings` is the single source of company name, currency, time zone and FY rule; config/tex.php is only the bootstrap fallback; `accounting_locked_at` freezes currency/time zone/year-start | One authority; later accounting cannot be silently reinterpreted. |
| D-035 | Business divisions, departments, sections, designations, cost centres are records, not enums; a department has one optional division (null = shared) | Configurable by the business; shared functions are not forced into a division. |
| D-036 | Access scopes: mode `all` vs `restricted` + pivot rows; empty restricted = nothing; divisions AND departments; null-division records stay visible; Super Administrators unrestricted; nobody edits their own scope; you can only grant within your own scope | Fail-closed, no silent widening, no escalation. |
| D-037 | Nothing in Organisation is deleted; deactivation is blocked while active dependants exist, and inactive parents cannot receive new children | History and references survive. |
| D-038 | Financial years follow the company's one-year rule, never overlap, and exactly one is "current" (administrator-designated); the resolver always takes an explicit date | Historical documents never depend on today's date. |
| D-039 | Seeder creates only missing records by stable code and never updates, reactivates or deletes; `Administrator` gets org permissions only when the role is first created | Preserves administrator edits and existing role assignments. |
| D-040 | Organisation tables use plain names (no `org_` prefix); the create migrations were edited rather than adding a rename migration (owner instruction; the local `tex_erp` already matched, only its stale migration record was removed) | Owner preference; avoids an extra migration while the project is young. |
| D-041 | `allowsDivision(null)` is false and `restrictDivisions()` excludes NULL-division rows by default; only Organisation structure uses `allowsStructure()` / `includeNull: true` | Future business data without a division can never bypass a division restriction. |
| D-042 | `CreateUser` dispatches `UserCreated`; Organisation copies a restricted creator's scope onto the new user | A restricted administrator cannot create an unrestricted account. |
