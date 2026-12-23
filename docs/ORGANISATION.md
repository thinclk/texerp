# Organisation Management (Phase 01.05)

Module: `app/Modules/Organisation`. It owns the company, locations, business divisions, operational sections, departments, designations, cost centres, financial years and user access scopes. It registers its pages in the **Administration** workspace through the navigation registry; the module itself does not depend on where its pages are displayed.

## Concepts

| Concept | Meaning |
|---|---|
| Company | One active legal company (Bluetex Private Limited, `BPL`). The authoritative source of name, currency, time zone and the financial-year rule (`CompanySettings`). |
| Factory location | A physical place (Main Factory). Not the same as a production section. |
| Business division | A configurable database record: **KNIT** Socks (Knit), **GARMENT** Garment (both *manufacturing*) and **SHARED** Shared Operations (*shared costs and services*). Future modules track revenue, purchases, labour, inventory, machinery, subcontracting and profitability per division. Shared costs are **not** allocated automatically. |
| Operational section | The physical/operational area of a factory (hierarchical). A child must share its parent's location and division. |
| Department | The administrative reporting hierarchy. Separate from sections: a department need not match a section. Optional division; no division = shared. |
| Designation | A job title; deliberately not tied to a department. |
| Cost centre | Hierarchical reporting dimension. *Group* cost centres only organise the tree and will never receive postings; *posting* cost centres do. No accounting or allocation exists yet. |
| Financial year | Explicit records (name, start, end, current, open/closed). |
| Access scope | Per-user restriction by business division and by department. |

## Seed data (`database/seeders/OrganisationSeeder.php`)

Confirmed business information: company legal name, abbreviation, Sri Lanka / LKR / Asia/Colombo / 1 April–31 March; Main Factory (`MAIN`); the three divisions; the financial year 2026/2027 (2026-04-01 – 2027-03-31).
Initial **editable defaults** (proposals, not facts): the section structure (codes `KNIT-MR`, `KNIT-PACK`, `KNIT-LINK`, `GARMENT`, `ADMIN`), the 17 departments, the 16 designations, the cost-centre tree (`BPL-MAIN` "Main - BPL" with five children) and every code.
Left blank on purpose: registration number, tax references, address, telephone, email, website, logo, and the departments' legacy ERPNext identifiers.
Behaviour: created only when the stable code does not exist; nothing existing is updated, reactivated or deleted; an existing company is never overwritten; no users, employees or transactions are created.

## Tables (plain names, InnoDB, foreign keys `RESTRICT`)

`companies` · `locations` (company) · `business_divisions` (company) · `operational_sections` (company, location, division, parent→self) · `departments` (company, parent→self, division?) · `designations` · `cost_centres` (company, parent→self, division?, `is_group`) · `financial_years` (company) · `user_access_scopes` (user, `division_mode`, `department_mode`) · `user_divisions` · `user_departments` (pivots). Codes are unique per company (designations: globally). Nothing is ever deleted: records are deactivated, and the database refuses to delete referenced rows.

## Access scopes

* `all` (the default, also when a user has no scope row) = unrestricted for that dimension. `restricted` = **only** the listed records; a restricted list that is empty grants **nothing**, never everything.
* Divisions and departments combine with **AND** wherever a record has both (e.g. a department must be in the department list *and* its division must be allowed).
* Business data with no division is hidden from division-restricted users; only Organisation structure with no division (company-wide groups, shared departments) stays visible. A user created by a restricted administrator starts with the creator's restrictions. Designations, locations, financial years and the company are not scoped.
* Super Administrators are always unrestricted and cannot be scoped.
* Nobody can change their own scope. An administrator can only hand out what their own scope covers (no "all" if they are restricted, no records outside their lists). Narrowing someone is always allowed. Creating or moving a record outside your own scope is refused.
* Enforcement: `AccessScope::restrictMaster()/restrictDivisions()/restrictDepartments()/allowsRecord()`, the master policies (`view/update/deactivate` check permission **and** scope), the generic list/record pages and the pick lists. Future HR, Inventory, Manufacturing and Accounting modules must use the same service for queries, permission checks, dashboards and exports. No employee, payroll or field-level control exists yet.

## Services

* `CompanySettings` – name, abbreviation, currency, time zone, financial-year rule; DB first, `config/tex.php` only when no company exists. The application header, sign-in page, Home and System Settings use it. `accounting_locked_at` (set by the future accounting module) freezes currency, time zone and year-start changes; existing financial-year rows are never rewritten by a rule change.
* `FinancialYearResolver` – `forDate()`, `forDateOrFail()`, `openForDateOrFail()`, `current()`. The transaction date is always an explicit argument; the clock is never used. `App\Support\FinancialYear` remains a pure date-maths helper.
* `AccessScope` – see above.

## Screens and routes (all under `/admin`, middleware: signed in, active, current session, password changed)

| Page | Route | Permission |
|---|---|---|
| Company | `org.company.show` `/organisation/company` | `org.company.view` (edit: `.update`) |
| Factory Locations, Business Divisions, Operational Sections, Departments, Designations, Cost Centres, Financial Years | `org.{key}.index/create/show` `/organisation/{key}[/create|/{id}]` | `org.{resource}.view/create/update/deactivate` (years: `close`) |
| User Access | `org.access.index` `/access`; per user: *Organisation Access* tab on the user page | `org.access-scopes.manage` |

Lists: search, filters, sort, per-page, record count, select-all/row selection, bulk Activate/Deactivate (Close/Reopen for years), list and tree view for departments, sections and cost centres, three-dots menu. Record pages follow the user-record layout (header with status and Save, inline fields, Not Saved badge, Record card, activity timeline, previous/next).

## Audit events

`org.<noun>.created|updated|activated|deactivated`, `org.financial_year.closed|reopened|made_current`, `org.company.updated|logo_changed`, `org.access_scope.changed`. Relations are logged by readable name.

## Known limitations

One active company only (no company switcher or multi-company UI). Company time zone is stored and validated but the application still runs on `APP_TIMEZONE` (changing stored timestamps' meaning is unsafe). Departments support one optional division (null = shared) rather than a many-to-many list. Scope applies to departments exactly as selected (descendants are not implied). Financial-year posting locks and cost-centre allocation arrive with accounting. Division/department scopes are not yet consumed by any business module because none exists. Legacy ERPNext identifiers are stored but not imported.
