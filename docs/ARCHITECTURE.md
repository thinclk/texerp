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
