# Tex ERP — Project Instructions for Claude Code

Tex is a manufacturing ERP for **Bluetex Private Limited (BPL)**. Read this file and `docs/ARCHITECTURE.md` before implementing any module. Update `docs/PROGRESS.md` and `docs/CHANGELOG.md` after every phase.

## Stack
Laravel 13 · PHP 8.4+ (local 8.5) · Blade · Livewire 4 (bundles Alpine.js) · Tailwind CSS 4 · Vite 8 · MySQL (InnoDB, utf8mb4) · Spatie Laravel Permission · PHPUnit · Docker (Nginx + PHP-FPM), Coolify-compatible.
Reference only: `C:\WorkSpace\schoolportal\schoolportal-backend`. Never copy its data, `.env` or credentials.

## Local environment (Windows)
`php` on PATH is XAMPP 7.4 — **too old**. Use PHP 8.5: `$env:Path="C:\xampp\php85;"+$env:Path` before `php`/`composer`/`artisan`.
Commands: `composer setup`, `composer dev`, `php artisan test`, `npm run build`, `vendor/bin/pint`.

## Business rules (must hold in every module)
- ONE legal company: Bluetex Private Limited. Two independent divisions: **Socks** and **Garment**, plus a shared **Operations** classification for common costs. Financial and operational reporting is separate per division.
- Departments, designations, cost centres and operational sections are **configurable data**, never enums or hardcoded lists.
- Employees have permanent and temporary assignments (with history). Employee→user account link is optional.
- Permissions are role-based and configurable (Spatie). Check abilities/policies, never role names.
- Future: machine-level inventory; inward and outward subcontracting.
- Data migration via Excel, CSV and JSON import/export. **No ERPNext API integration** initially.
- Document numbering is configurable (prefix/format/series per document type and financial year).
- Transactional documents follow **Draft → Submit → Cancel → Amend**. Submitted documents are immutable; changes happen by cancel + amend.
- Company name/abbreviation, currency (LKR) and financial year (1 Apr–31 Mar) are settings (`config/tex.php` defaults now, DB settings later). Never hardcode them; use `config('tex.*')` / `App\Support\FinancialYear`.
- Time zone Asia/Colombo, locale `en`. Store timestamps in the app time zone as Laravel does; money as integer minor units or `decimal(18,2)`, never float.

## Architecture rules
- Modular monolith. Business code lives in `app/Modules/<Module>/` (Core, Organisation, HR, Attendance, Leave, Payroll, Inventory, Purchasing, Selling, Manufacturing, Subcontracting, Quality, Accounting, Assets, Maintenance, Reporting). Each module owns its domain logic; other modules use its Actions/Services/Events only.
- Business logic goes in **Actions** (one use case each, `execute()`) and **Services**, never in controllers, Livewire components or Blade. UI and future REST API call the same Actions.
- Top-level `app/Http`, `app/Livewire`, `app/Support`, `app/Providers`, `app/Models` hold only cross-cutting/shared code. Do not create top-level `Actions/Services/Contracts/...` folders; they live inside modules. Create folders when the first real class needs them. No empty placeholder classes or speculative abstractions.
- Detailed conventions: `docs/ARCHITECTURE.md`.

## Conventions (summary)
- Classes StudlyCase; methods camelCase verbs; Actions named `VerbNoun` (`SubmitPurchaseOrder`); Enums StudlyCase with TitleCase cases.
- Tables: plural snake_case, module-prefixed (`hr_employees`, `inv_stock_ledger_entries`); Core/framework tables unprefixed. Exception by owner decision: Organisation tables are unprefixed (`departments`, `cost_centres`, …); other modules keep their prefix unless told otherwise. FK `<singular>_id`. All business tables use InnoDB, `id` bigint, timestamps, soft deletes where records must be retained. Exception by owner decision: the Organisation tables are unprefixed (`departments`, `cost_centres`, `financial_years` …); other modules keep their prefix unless told otherwise.
- Routes: named `<module>.<resource>.<action>` (`hr.employees.index`); module route files grouped with prefix + middleware; API under `/api/v1` returning the JSON envelope in the architecture doc.
- Validation in Form Requests (or Livewire Form objects calling the same rules). Authorisation via Policies + Spatie permissions named `<module>.<resource>.<ability>`.
- Blade components: anonymous under `resources/views/components` (`<x-ui.button>`); use semantic colour tokens (`bg-surface`, `text-muted`, `border-line`, `text-brand`), no raw palette colours. Module views in `resources/views/modules/<module>`.
- Livewire components are thin: bind state, call Actions.
- Every change gets tests (PHPUnit, `tests/Feature`, `tests/Unit`). Tests must not require built assets or production data.
- Migrations: **no alter migrations** (owner rule, pre-production, no exceptions, even when a task asks for an upgrade path): add new columns to the existing create migration of the table, and bring `tex_erp` up to date by a one-off script after a backup (never `migrate:fresh`). Always include `down()`.
- No secrets in git. `.env` is untracked; `.env.example` has placeholders only.

## Process
- Work phase by phase per `docs/DEVELOPMENT_ROADMAP.md`; **stop and wait for approval after each phase**. Do not implement later-phase features early.
- Record decisions in `docs/DECISIONS.md`, schema in `docs/DATABASE_SCHEMA.md`.
- Do not run migrations against any database other than the local `tex_erp` dev database.

## Core / access conventions (added Phase 01.02–01.04)
- Permissions are declared in `App\Modules\Core\Support\PermissionCatalog` (`module.resource.ability`) only when the feature exists; roles are data. New modules add their permissions there, nav items via `NavigationRegistry`, and audit events via `AuditLogger`.
- Actions take the acting `User` first and authorise via `Gate::forUser($actor)`. Invariants that must hold even for Super Administrators (they bypass Policies) are enforced inside Actions.
- Tests run on MySQL `tex_erp_test` (never `tex_erp`). Seeders: `docs/SEEDERS.md`.

## Frontend independence and API readiness
Backend must stay reusable by a future React/Next.js or mobile frontend: no business logic in Blade/Livewire/controllers; Actions authorise themselves (Policies + Spatie); validation in reusable rule classes/Form Requests; audit inside Actions; never rely on UI visibility for security; keep identities Sanctum-compatible; future API under `/api/v1` with API Resources that never expose sensitive fields (and with CORS, CSRF/cookie, token revocation, rate limiting when introduced). Do not build API endpoints until a phase calls for them.

## Security conventions (added in the 0.2.1 hardening pass)
- Never exempt a request from an access rule because of a header (`X-Livewire`, `Accept`, …). Livewire updates are covered by *persistent middleware*; add any new account-state middleware to `CoreServiceProvider::boot()`'s list.
- Revoke access only through `RevokeUserAccess` (sets `sessions_revoked_at`, rotates remember token, deletes DB sessions). Production `SESSION_DRIVER=database`.
- Never keep plaintext secrets in public/locked Livewire properties (they are serialised to the browser). Use a protected property for a single response. Add new secret field names to `dontFlash` and `tex.audit.redact`.
- Never log or audit a raw login identifier; use the fingerprint. Never trust `email` unless `email_verified_at` is set.
- Actions validate with the shared rule classes and authorise themselves; the UI is never the only enforcement. Locking reads (`lockForUpdate`) for invariants such as the last Super Administrator.
- New tables get their own create migration; columns go into the existing create migration (see above). No `migrate:fresh/reset` on `tex_erp`; destructive test runs only on `tex_erp_test`.

## Record page (detail view) convention — applies to EVERY module
Modelled on the ERPNext form; the Users page (`modules/core/users/show.blade.php`) is the reference implementation.
- List pages: first column checkbox per row + select-all in the header (current page). The selection count REPLACES the column titles in the header row ("N users selected · Clear") so nothing above the table moves. Page-header buttons, left to right: primary **New** button, then a bulk **Actions** menu that appears ONLY while rows are ticked, then an always-visible **three-dots** menu with module-specific options (Users: refresh). The "Showing a–b of n" count sits at the right end of the filter toolbar (`x-ui.record-count`); the footer holds only "Rows per page" and the pager (`x-ui.pagination :count="false" :per-page="true"`). No per-row action menus; rows are opened by clicking the name. No avatars/images in list rows (they live on the record page, in the Record card). Every table is paginated (`x-ui.pagination`). Record links get `hover:underline`.
- Record page header: breadcrumbs (`x-ui.breadcrumbs`, text-sm, spaced), large title, status badge and a `Not Saved` (`wire:dirty`) badge beside it; on the right Actions menu, previous/next arrows (list order, newest first) and a primary **Save** button. No separate Edit button/page: fields are editable in place when the user has the update ability (disabled otherwise); Save calls the Action.
- Tabs for the record's sections (e.g. Details, Roles & Permissions, Settings). Details tab = Basic Info card (editable, 2/3 width) + a compact `x-ui.record-info` card (1/3) with created / last updated and module-specific facts (e.g. last login).
- **New record = same page as an existing record** (same header, tabs, Basic Info + Record cards). Mark required fields with *, optional ones "(optional)", and show auto-filled values (status, created, etc.) in the Record card as "set automatically / filled in when you save".
- No separate "permission matrix" pages: a role's permissions are edited on the role's own page.
- Below the tabs, on every tab: an **Activity** timeline for that record (audit entries as sentences via `AuditSentence`, "Show more"), shown only with the audit-view permission. The global Activity Log page is separate.

## Navigation convention
Sidebar = workspaces plus one level of functional **sub-workspaces** (owner requirement 0.6.1); never lists, masters or record pages. A module registers `Workspace`s (`parent:` for a sub-workspace) and `NavItem`s (workspace key + section + permission + description) in its service provider, and dashboard figures via `NavigationRegistry::provide()`, which must apply permission and access scope. Build breadcrumbs with `Breadcrumbs::for($workspaceKey, $tail)`, never by hand. Never show a link or figure the user cannot access, and never register a link before its page exists (reserve future areas with `available: false`). See docs/ARCHITECTURE.md "Navigation".

## Organisation module (Phase 01.05)
Details in `docs/ORGANISATION.md`. Rules for every later module:
- Company name / currency / financial-year rule come from `Organisation\Services\CompanySettings` (DB first); never read `config('tex.company…')` outside bootstrap defaults. Resolve the financial year of a transaction with `FinancialYearResolver::forDate($transactionDate)`, never from today's date.
- Business divisions (KNIT, GARMENT, SHARED), departments, sections, designations and cost centres are database records, never enums. Reference them by foreign key; keep Knit and Garment separately identifiable in every transactional table.
- Business data MUST carry a division (not null); `AccessScope::allowsDivision(null)` is false and `restrictDivisions()` excludes NULL-division rows. Only Organisation structure may be company-wide (`allowsStructure()`). Users created by a restricted administrator inherit that administrator's restrictions (CreateUser dispatches `UserCreated`).
- Every list, dashboard figure, export and permission check over division- or department-related data must go through `Organisation\Services\AccessScope` (`restrictDivisions`, `restrictDepartments`, `allowsDivision`, `allowsDepartment`). A restricted scope with no records means NO access.
- New masters: model + policy + `Save*` action (extends `SaveMasterRecord`) + a small `Masters\*Master` UI definition; the generic `MasterIndex` / `MasterRecord` pages render it.

## HR module (Phases 01.06–01.07) — rules for later modules
Details in `docs/HR.md`.
- The employee `id` is the immutable identity. Reference employees by `hr_employees.id`; never by code. Codes change on confirmation and every code ever issued stays in `hr_employee_codes` (never reused).
- Category (temporary/permanent), EPF registration, employment type, salary calculation type and status are independent; never infer one from another and never derive statutory eligibility from them.
- Confirmation is never automatic. Home assignment changes only through `TransferEmployee` (dated, applied by `hr:apply-transfers`). A temporary *assignment* is not the Temporary *category*.
- Anything touching employees must go through `Employee::visibleTo($user)` (division AND department scope) and `HR\Services\EmployeeAccess::ensure(...)` in Actions. Compensation, banking, EPF, personal data and documents each need their own permission; never place their values in public Livewire properties, audit values, logs or the timeline.
- Numbers (employee codes, EPF numbers) come from `NumberingService`; EPF numbers are strings and only ever suggested.
- New masters can reuse the generic pages: `Masters::register()`, `Master::routePrefix()`, `OrgModel::auditPrefix()`. After `</x-slot:name>` leave a space or newline before an `@endif`/`@endunless` (Blade will not compile it otherwise).
- Seeders for HR (`HrSeeder`) create only missing approved configuration; never seed employees, pay, EPF or bank data. Real employee data is entered through the application (docs/HR.md §11), never committed.
- List pages use the filter builder (`HasFilterBuilder` trait + `x-ui.filter-button`/`x-ui.filter-chips`): declare `filterFields()` (select / date / text; `column` or an `apply` closure), keep the query scope-limited, and never offer a field the viewer may not see.

## Scheduling (Phase 01.08) — rules for later modules
Details in `docs/SCHEDULING.md`.
- Read planned schedules only through `HR\Services\ScheduleResolver`; never from assignment or roster tables. A schedule is not attendance.
- Precedence: roster entry → employee shift assignment → calendar default shift → unassigned; calendar: employee → department → division → company default.
- Shift and calendar definitions are dated versions; never update a past version. Roster entries are superseded or cancelled, never edited or deleted.
- Recognition windows are neither grace periods nor overtime. A `null` threshold means undecided.

## Attendance (Phase 01.09) — rules for later modules
Details in `docs/ATTENDANCE.md`.
- Raw punches (`hr_attendance_punches`) are immutable and never deleted. Never write attendance figures by hand: they come from `AttendanceProcessingService`; changes go through approved corrections.
- Every source of events goes through `PunchIngestor` with `RawPunch` values. Device identifiers come only from explicit mappings.
- Payroll/Overtime/Leave consume **verified** records (`review_status = verified`); candidate overtime minutes are not approved overtime.
- Attendance queries use `Record::visibleTo()` / the models' `visibleTo()`; unmatched events need `attendance.checkins.unmatched` and an unrestricted scope.

## Leave, Overtime, Payroll (0.7.0) — rules for later modules
Details in `docs/LEAVE_OVERTIME.md`, `docs/PAYROLL.md`, `docs/HR_GO_LIVE_READINESS.md`.
- A missing policy is a payroll **blocker**, never a silent omission; "not applicable" must be an explicit saved decision. Never invent rates, entitlements or formulas.
- Finalised slips are immutable snapshots; `PeriodLocks` closes the period for attendance, leave and overtime. Lock employees before the first ordinary read in payroll transactions.
- Dashboard figures: provided by each module through `NavigationRegistry::provide()`, permission- and scope-checked; absence only when confirmed, draft amounts labelled draft.
