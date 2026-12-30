# Roles and permissions

Spatie Laravel Permission, guard `web`. Roles are **data**; code checks **permissions** (Policies/Gates), never role names — with one deliberate exception: the protected built-in `Super Administrator` role.

## Naming: `module.resource.ability`
Single source of truth: `App\Modules\Core\Support\PermissionCatalog`. A permission exists only because a feature exists; creating one never grants access. `PermissionSeeder` creates catalog entries (additive, idempotent).

| Resource | Abilities |
|---|---|
| core.users | view, create, update, activate, deactivate, suspend, reset-password, assign-roles |
| core.roles | view, create, update, delete |
| core.permissions | view, assign |
| core.audit | view |
| core.settings | view *(no `update`: settings are read-only until a settings store exists)* |

Future modules add their own resources and actions (submit, cancel, amend, approve, import, export, print…) to the catalog when those features ship; the role-permission matrix builds its columns from the catalog automatically.

## Seeded roles
Super Administrator (protected, holds everything implicitly), Administrator, Management, HR Manager, HR Officer, Accountant, Production Manager, Production Supervisor, Storekeeper, Sales Officer, Purchasing Officer, Quality Inspector, Employee.
Only **Administrator** receives default permissions (all `core.*`). Every other role starts empty and is granted access by administrators / by the module that introduces its features. Defaults are applied only when a role is first created, so re-seeding never undoes customisation. Every signed-in user can use Home and their own Account pages without any permission.

## Enforcement layers
1. Route middleware `can:<permission>` (direct-URL access).
2. Policies (`UserPolicy`, `RolePolicy`, `AuditLogPolicy`) and `mount()` checks on Livewire pages.
3. **Actions authorise again** (`Gate::forUser($actor)->authorize(...)`), so Livewire actions, future API and console use share one enforcement point.
4. Hidden buttons are convenience only.
5. `Gate::before`: inactive accounts and accounts owing a password change are denied everything; Super Administrators pass everything. Because Super Administrators bypass policies, invariants that must hold for everyone live **inside the Actions**.

## Privilege-escalation rules (`PrivilegeGuard`)
- A role is *manageable* by an actor when every permission it holds is also held by the actor; the protected role only by a Super Administrator.
- A user is manageable when they are not a Super Administrator (unless the actor is one) and all their roles are manageable. Administrators therefore cannot edit, reset, suspend or re-role Super Administrators or anyone outranking them.
- You can only grant permissions you hold; you cannot edit the permissions of a role you hold; nobody changes their own roles or status.
- Role/permission changes run in DB transactions and are audited.
- The Super Administrator role cannot be renamed, deleted, or have permissions edited. The **last active Super Administrator** cannot be deactivated, suspended or have the role removed (row-locked check).
- Roles in use cannot be deleted.

## Future access restrictions (design, not yet implemented)
Only module/resource/action permissions exist today. **Division, department, record-level and sensitive-field restrictions are not implemented** (no such data exists yet).
Planned integration, so later modules slot in without redesign:
- **Resource scopes:** a model that is division/department-scoped gets a query scope (`->visibleTo($user)`) driven by the user's grants (e.g. employee→assignments, user→allowed divisions), applied in every list query and in `Policy::view` — "authorised queries".
- **Record rules:** Policies receive the record and compare it to the user's scope in addition to the ability permission (`hr.employees.update` AND employee ∈ my scope).
- **Sensitive fields:** separate permissions such as `hr.employees.view-salary`, `hr.employees.view-bank`, checked when building resources/Blade/exports; absent permission ⇒ field omitted (not merely hidden). Production supervisors get none by default.
- **Divisions** (Socks/Garment/Operations) will be configurable data; scopes reference division IDs, never names.

## Validation and authorisation live in Actions (0.2.1)
`CreateUser`, `UpdateUser`, `CreateRole`, `UpdateRole`, `SyncUserRoles` and `SyncRolePermissions` authorise first (policy + `PrivilegeGuard`) and then validate with the shared `UserRules`, `PasswordRules`, `RoleRules` (or an equivalent shape check for id/name lists), throwing `ValidationException`. A future API controller, import job or console command therefore gets the same guarantees as the Livewire forms; the UI still validates for early feedback. A Livewire component may not be the only place a rule is enforced.

Livewire re-runs `Authorize` and the account-state middleware on every update, and each Action re-checks its ability, so hiding a button is never the control.

## Organisation permissions (Phase 01.05)
`org.company.{view,update}`; for locations, divisions, sections, departments, designations and cost-centres: `org.<resource>.{view,create,update,deactivate}` (deactivate = activate and deactivate); `org.financial-years.{view,create,update,close}` (close = close, reopen, set current); `org.access-scopes.manage`. Seeded into the permission table only; no existing role is changed (the `Administrator` role receives them only if it is created fresh). Grant them to roles on the role page. Policies check the permission **and** the user's division/department scope for scoped masters. Managing scopes additionally requires being able to manage the target user (PrivilegeGuard) and never applies to oneself.

`core.settings.update` (added with the settings table) allows changing the editable system settings; `core.settings.view` stays read-only. Existing roles are not given it automatically.

## HR permissions (Phases 01.06–01.07)
Declared in `PermissionCatalog` (module `hr`), granted to nobody automatically; Super Administrators pass every check. Each Action checks the permission **and** the employee's division/department scope (`EmployeeAccess`).
`hr.dashboard.view` (opens the workspace) · `hr.employees.{view,create,update,manage-status,enter-existing,assign-code,link-user,deactivate-user}` · `hr.personal.{view,update}` (DOB, NIC, passport, contact, addresses, emergency contacts, photograph) · `hr.confirmations.{view,confirm,extend}` · `hr.epf.{view,manage}` · `hr.compensation.{view,update}` · `hr.banking.{view,update}` · `hr.documents.{view,upload}` · `hr.transfers.{view,create,cancel}` · `hr.assignments.{view,create,cancel}` · `hr.history.{view,update}` · `hr.masters.{view,create,update,deactivate}` (all five HR masters) · `hr.settings.{view,update}` · `hr.numbering.{view,update}` · `hr.shift-types.{view,create,update,deactivate}` · `hr.working-time-rules.{view,create,update,deactivate}` · `hr.working-calendars.{view,create,update,deactivate,assign}` · `hr.holiday-lists.{view,create,update,deactivate}` · `hr.shift-assignments.{view,create,update,bulk}` (update = end / cancel; bulk = more than one employee) · `hr.roster.{view,schedule,override,holiday-work,cancel}` (override = one person one day; schedule = anything larger; holiday-work = rostering on a weekly off or holiday; cancel = cancel or revise an entry). Employee-level actions also require the employee to be inside the division and department scope; shift, rule, calendar and holiday configuration is company-wide.
Independence: compensation, banking, EPF, personal information and documents each have their own permission and their own component/route; the timeline, list filters, dashboard figures and Activity entries for them are filtered by the viewer's permissions. Deactivating a linked user account needs `hr.employees.deactivate-user` **and** `core.users.deactivate`. Linking needs `hr.employees.link-user` and `core.users.view`, and grants nothing.

## Attendance (01.09) — none granted by default
| Resource (`attendance.`) | Abilities |
|---|---|
| dashboard | view |
| records | view, process, history (revisions and activity; activity also needs core.audit.view) |
| checkins | view, import (also needs unrestricted scope), manual, exclude, unmatched (also needs unrestricted scope) |
| devices | view, create, update, deactivate, map |
| exceptions | view, review |
| corrections | view, create, submit, approve |
| verification | verify, unlock, override |
| reports | view, export |
| settings | view, update |

Employee-level actions also enforce the division and department scope. `attendance.*` events appear in the global Activity Log only for unrestricted users who may view all employees.

## Workspace visibility (0.6.1)
No new permission. `hr.dashboard.view` opens the HR overview only. A sub-workspace (Employee Lifecycle, Shifts & Attendance, HR Configuration) appears when the user holds the permission of at least one link in it, so a role with e.g. only `attendance.records.view` now sees Human Resources > Shifts & Attendance without the overview. Each dashboard figure still needs its own permission and follows the division/department scope.

## Leave, Overtime and Payroll (01.10–01.12) — none granted by default
| Resource | Abilities |
|---|---|
| leave.requests | view, create, submit, approve, cancel |
| leave.self | use |
| leave.balances | view, manage |
| leave.types | view, create, update, deactivate |
| leave.settings | view, update |
| leave.reports | export |
| overtime.claims | view, detect, review, submit, approve, cancel |
| overtime.rules | view, create, update, deactivate |
| overtime.reports | export |
| payroll.runs | view, generate, adjust, finalise, reverse, pay |
| payroll.slips | view |
| payroll.structures | view, update |
| payroll.inputs | view, manage, approve |
| payroll.loans | view, manage |
| payroll.settings | view, update |
| payroll.reports | export |

Salary data needs `payroll.*`; holding a report export permission alone shows nothing.

## Dashboard visibility (0.7.0; no new permissions)
| Figures | Permission |
|---|---|
| Employees, workforce, lifecycle charts | `hr.employees.view` |
| Present, absent, late, attendance charts | `attendance.dashboard.view` |
| Requires attention | each line its own `attendance.*.view` / `hr.shift-assignments.view` |
| Leave cards and lists | `leave.requests.view` |
| Pending overtime | `overtime.claims.view` |
| Payroll amounts and charts | `payroll.slips.view` |
| Payroll progress and readiness | `payroll.runs.view` |
| Advances and loans | `payroll.loans.view` |
| Setup readiness lines | the view permission of the page each links to |
All are limited by the viewer's division and department scope (setup readiness is company configuration).
