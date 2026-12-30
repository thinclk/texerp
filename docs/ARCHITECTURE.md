# Architecture and Conventions

## Style
Modular monolith on standard Laravel. Presentation (Blade/Livewire, later REST controllers) → Actions/Services → Models. Business logic never lives in controllers, Livewire components or Blade.

## Directory structure
```
app/
  Http/{Controllers,Middleware,Requests}   shared HTTP layer (shell, auth) — module HTTP code lives in the module
  Livewire/                                shared/shell Livewire components only
  Models/                                  cross-cutting models (User)
  Modules/<Module>/                        business code, one directory per module
      Models/ Actions/ Services/ Enums/ Events/ Listeners/ Jobs/ Policies/
      Http/{Controllers,Requests}/ Livewire/ routes.php README.md
  Providers/  Support/                     framework wiring, small shared helpers
bootstrap/ config/ database/{factories,migrations,seeders}
docker/{nginx,php}  docs/  public/
resources/{css,js,views/{layouts,components,livewire,modules/<module>}}
routes/  storage/  tests/{Feature,Unit}
```
**Deviation from the proposal (D-003):** top-level `app/Actions`, `Services`, `Contracts`, `Enums`, `Events`, `Listeners`, `Jobs`, `Policies` are *not* created. They would duplicate the per-module folders and blur ownership. Genuinely cross-module code goes in `Modules/Core`. Sub-folders inside a module are created when the first class needs them.

## Modules
Core, Organisation, HR, Attendance, Leave, Payroll, Inventory, Purchasing, Selling, Manufacturing, Subcontracting, Quality, Accounting, Assets, Maintenance, Reporting. Each has a README stating its scope. Rules:
- A module owns its tables and domain logic. Others call its Actions/Services or listen to its Events — no cross-module writes to foreign tables.
- Dependencies point toward Core/Organisation; Core depends on nothing.
- Module service providers/route files are registered when a module gets its first real code (not before).

## Naming
- Classes StudlyCase; Actions `VerbNoun` with a single public `execute()`; Services `NounService`; Events past tense (`PurchaseOrderSubmitted`); Policies `<Model>Policy`; Form Requests `<Verb><Model>Request`.
- Tables: plural snake_case with module prefix (`hr_employees`, `inv_items`, `acc_journal_entries`); Core and framework tables unprefixed. Columns snake_case; FKs `<singular>_id`; pivot tables alphabetical singular pair.
- Migrations in `database/migrations` (single ordered history), file name `YYYY_MM_DD_HHMMSS_create_hr_employees_table`.

## Routes
- Web names `<module>.<resource>.<action>`; URL `/hr/employees`. Module route file grouped: `Route::middleware(['web','auth'])->prefix('hr')->name('hr.')->group(...)`.
- API: `/api/v1/<module>/<resource>`, `routes/api.php` not enabled until needed (Phase 01.03 introduces token auth decision).

## Frontend
- Blade layouts in `resources/views/layouts` (used as `<x-layouts::app>`); reusable anonymous components in `resources/views/components` namespaced by purpose (`<x-ui.button>`, `<x-form.input>`).
- Livewire 4 components: shared in `app/Livewire`, module ones in `app/Modules/<M>/Livewire`. Thin: validate via Form Requests/Form objects, call Actions.
- Alpine comes bundled with Livewire (single instance imported in `resources/js/app.js`).
- Tailwind 4 with semantic tokens (`bg-canvas`, `bg-surface`, `bg-surface-muted`, `border-line`, `text-ink`, `text-muted`, `text-brand`, `success/warning/danger`) defined in `resources/css/app.css`; dark mode via `.dark` class and token overrides — components do not need `dark:` variants. Compact type scale (base 14px). System font stack.
- Responsive: mobile-first; tables scroll horizontally on small screens.

## Validation, authorisation
- Form Requests for HTTP; the same rule sets reused by Livewire forms. Authorise in the Action entry point or Policy, using permission names `<module>.<resource>.<ability>` (`hr.employees.update`). Roles are data; code checks permissions.

## Documents lifecycle
Transactional documents have `status` (draft, submitted, cancelled) plus `amended_from_id`. Only drafts are editable. Submit locks the document and posts effects (stock, ledger); Cancel reverses them; Amend creates a new draft linked to the cancelled one. Implemented once in Core (Phase 01.06+) and reused. Numbering via configurable series (Core).

## Exceptions & API responses
- Domain failures throw module exceptions extending a Core `DomainException`; rendered as validation/422-style messages in UI and JSON in API. Unexpected errors are logged and show a generic page; `APP_DEBUG=false` outside local.
- API envelope: success `{ "data": ..., "meta": {...} }`; error `{ "message": "...", "errors": { "field": ["..."] } }` (Laravel's native shape); standard HTTP codes; pagination via `meta`/`links`.

## Audit logging
Phase 01.10 introduces an audit trail (who, when, what changed, old/new values) via a Core trait/observer on business models. Until then, no ad-hoc logging of business changes.

## Configuration
Environment-specific values in `.env`; application defaults in `config/tex.php`; business-editable values move to a Core settings table (Phase 01.05). Never call `env()` outside config files. Never hardcode company, currency, financial year or division names in code.

## Testing
See `docs/TESTING.md`.

## Core module (Phases 01.02–01.04)
`app/Modules/Core`: `CoreServiceProvider` (routes, policies, Gate rules, Livewire components, navigation items, middleware aliases), `routes.php`, `Actions/{Auth,Users,Roles,Account}`, `Services/{AuditLogger,PrivilegeGuard}`, `Navigation/{NavItem,NavigationRegistry}`, `Support/{PermissionCatalog,PasswordRules,UserRules}`, `Policies`, `Enums`, `Livewire/*` (thin; they call Actions through `InteractsWithActions`), `Http/{Controllers,Middleware,Requests}`. Views: `resources/views/modules/core`. Actions take the acting `User` first and authorise themselves, so the future REST API reuses them unchanged. Other modules register nav items with `NavigationRegistry`, permissions in `PermissionCatalog`, and audit via `AuditLogger`. See PERMISSIONS.md, AUTHENTICATION.md, DESIGN_SYSTEM.md. The Audit logging section above is now implemented by `AuditLogger` (Core), recording explicit events from Actions.

## Frontend independence and API readiness
Blade/Livewire/Alpine is today's frontend; a React/Next.js SPA or mobile apps may follow. Rules for all work:
- Business logic lives in module **Actions/Services**, never in Blade, Livewire or controllers. Actions take the acting `User` and authorise themselves (Policies + Spatie permissions), so web, API and console share one enforcement point. Frontend visibility is never security.
- Validation rules live in reusable classes (`UserRules`, `PasswordRules`, `RoleRules`, Form Requests) used by Livewire now and API Form Requests later.
- Auditing happens inside Actions via `AuditLogger`, so every interface is audited identically.
- Identities (`users`, roles, permissions) are frontend-neutral and remain compatible with Laravel Sanctum (SPA cookie and mobile token auth). Sanctum is **not** installed yet.
- Future REST API: `/api/v1/<module>/<resource>`, Laravel API Resources that whitelist fields (never serialising password, tokens, `avatar_path`; `User` already hides them), same Actions, same Policies. When introduced it must also bring CORS, cookie/CSRF (SPA), token expiry and revocation (incl. on deactivation/password change) and rate limiting.
- **No API endpoints are built during the Blade-only phase** (`routes/api.php` stays absent).

## Navigation: workspaces and sub-workspaces
The sidebar lists **workspaces** and, one level below them, **sub-workspaces**. Lists, masters and records never appear in it; they are reached from a workspace dashboard. `Workspace` = key, label, icon, description, order, `parent`, `route` (bespoke dashboard route, else `/workspace/{key}`), `permission`, `available`, `sections`, `stats`, `charts`.
- `NavigationRegistry`: `registerWorkspace()`, `register()` (links), `provide($key, stats:, charts:)` (figures from any module); `workspaces()` / `children()` feed the sidebar, `landing()` the dashboard, `trail()` the breadcrumbs (`Navigation\Breadcrumbs::for($key, $tail)`), `activeKey()` the highlight, `accountMenu()` the profile dropdown.
- Visibility: a link needs `available`, an existing route and its permission. A workspace can be opened when it is `available`, holds a visible link or sub-workspace, and the user has its `permission` if it sets one. A parent is listed when it can be opened or a sub-workspace can; without its own permission its entry leads to the first sub-workspace. Unknown or unavailable = 404, not permitted = 403. Visibility is convenience only; routes and Actions enforce permissions themselves.
- Providers receive the user, run only for a workspace the user may open, and must apply permission **and access scope per figure** (`HR\Services\HrDashboard`, `Attendance\Services\AttendanceWorkspaceMetrics`). No fictional figures, no placeholder links.
- HR: `hr` (overview, `hr.dashboard.view`) → `hr-lifecycle`, `hr-time`, `hr-config`; `hr-leave` and `hr-payroll` are live; `available: false` still reserves unbuilt areas. Attendance links register into `hr-time`, its settings into `hr-config`.

### Adding sub-workspaces to a future module (no sidebar code)
```php
$nav->registerWorkspace(
    new Workspace('stock', 'Inventory', 'columns', route: 'stock.dashboard', permission: 'inventory.dashboard.view'),
    new Workspace('stock-yarn', 'Yarn', 'columns', order: 10, parent: 'stock', sections: ['Stock']),
);
$nav->register(new NavItem('yarn-lots', 'Yarn Lots', 'clipboard', 'inventory.lots.index', 'stock-yarn', 'Stock', permission: 'inventory.lots.view'));
$nav->provide('stock-yarn', stats: fn (User $user) => [...], charts: fn (User $user) => [...]);
```
To open a reserved area, remove `available: false` and register its links; until a permitted link exists it stays hidden. Pages use `Breadcrumbs::for('stock-yarn', ['Yarn Lots' => null])`; a `Master` returns the key from `workspace()`.
- Extension points prepared: `@stack('header-tools')` in the header for global search / favourites.

## Organisation module
`app/Modules/Organisation`: `Models/` (OrgModel base; `IsHierarchical` trait for parent/child with cycle detection), `Services/` (`CompanySettings`, `FinancialYearResolver`, `AccessScope`), `Actions/` (`SaveMasterRecord` template + one subclass per master, `SetMasterActive`, `SaveFinancialYear`, `SetFinancialYearState`, `UpdateCompany`, `StoreCompanyLogo`, `SetUserAccessScope`), `Policies/` (`MasterPolicy` = permission AND access scope), `Masters/` (UI definitions rendered by the generic `Livewire\MasterIndex` / `MasterRecord`), `Livewire/` (`CompanyRecord`, `AccessIndex`, `UserAccessPanel`). The module registers its own nav items into the `administration` workspace; the Core user page embeds `org.user-access` only when the module is installed. All business rules live in Actions/Services, so a future `/api/v1` can reuse them unchanged.

## HR module (Phases 01.06–01.07)
`app/Modules/HR`: `Models`, `Enums`, `Actions` (one use case each; they authorise through `Services\EmployeeAccess`), `Services` (`NumberingService`, `EmployeeOrganisationValidator`, `EmployeeTimeline`, `TransferApplier`, `HrDashboard`, `HrSettings`), `Policies`, `Masters` (UI descriptions for the generic master pages), `Livewire` (thin), `Http/Controllers` (dashboard, private document download, photo), `Console` (`hr:apply-transfers`), `routes.php`. Registers workspace `hr` (permission `hr.dashboard.view`) with sections *Employee Management* and *HR Configuration*. Masters reuse the Organisation generic pages: `Masters::register()` lets a module contribute masters; `Master::routePrefix()/workspace()/route()` and `OrgModel::auditPrefix()` make the pages, breadcrumbs and audit events module-aware. Sensitive areas (compensation, banking, documents, history) are separate Livewire components that authorise on every request and keep secrets out of component state. Full detail: docs/HR.md.

## Scheduling is read through one service
Attendance, Overtime and Payroll consume planned schedules only through `HR\Services\ScheduleResolver` (docs/SCHEDULING.md). Configuration that affects past results is versioned by date.

## Attendance
The `Attendance` module reads schedules only through `ScheduleResolver`. Calculation is a pure class (`AttendanceCalculator`); persistence and association live in `AttendanceProcessingService`; all event sources share `PunchIngestor`. Actions authorise, so a future API can call them unchanged.

## Leave, Overtime, Payroll, Reporting
Attendance reads approved leave through `LeaveSource` (bound by Leave) and announces changes with `AttendanceRecordRevised` (Overtime flags affected claims). `App\Support\PeriodLocks` lets Payroll close a period without Attendance, Leave or Overtime depending on it. Reports are registered in `ReportRegistry`.

## Dashboard blocks
Modules contribute cards (`label`, `value`, `route`, `hint`) and blocks (`bars`, `donut`, `columns`, `line`, `table`, `list`) through `NavigationRegistry::provide()`. `list` blocks with the same title from different modules are shown as one (used for *Setup readiness*). Every provider checks permission and scope itself.
