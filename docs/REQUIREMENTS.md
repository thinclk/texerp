# Requirements

## Business requirements (confirmed)
| ID | Requirement |
|---|---|
| BR-01 | One legal company: Bluetex Private Limited |
| BR-02 | Two independent manufacturing business divisions: Socks and Garment |
| BR-03 | Shared Operations classification for common costs |
| BR-04 | Separate financial and operational reporting for each division |
| BR-05 | Configurable departments, designations, cost centres and operational sections |
| BR-06 | Employee permanent and temporary assignments, with history |
| BR-07 | Optional employee-to-user account relationship |
| BR-08 | Configurable role-based permissions |
| BR-09 | Future machine-level inventory |
| BR-10 | Inward and outward subcontracting |
| BR-11 | Excel, CSV and JSON data migration (import/export) |
| BR-12 | No ERPNext API integration initially |
| BR-13 | Configurable document numbering |
| BR-14 | Draft, Submit, Cancel and Amend document lifecycle |

## Non-functional requirements
- Laravel backend independent of the UI; REST-API-ready.
- Audit trail for business changes (Phase 01.10).
- Reproducible builds; Docker/Coolify deployment; no secrets in version control.
- Responsive UI with light/dark themes.
- Automated tests for every phase.

## Open questions (to resolve before the relevant phase)
- Cost-allocation rules for shared Operations costs (Accounting phase).
- Whether divisions share items/warehouses or keep them separate (Inventory phase).
- Chart of accounts: single with division dimension vs. per division (Accounting phase).
- Statutory payroll rules (EPF/ETF/APIT) (Payroll phase).

## Organisation requirements (implemented in Phase 01.05)
One legal company with database-backed settings; locations separate from sections; Knit and Garment divisions independently identifiable, Shared Operations kept separate with no automatic allocation; hierarchical sections, departments and cost centres; designations independent of departments; configurable financial years resolved by transaction date; per-user division/department access scopes reusable by later modules. See docs/ORGANISATION.md.
