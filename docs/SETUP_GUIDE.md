# Tex ERP — what each module is for, and the order to set things up

Plain-language guide for administrators. "Available" means it exists in the application today; "Planned" means it is on the roadmap and has no screens yet.

## 1. The modules

### Available now

| Module | Purpose | Where to find it |
|---|---|---|
| **Core** — sign-in and accounts | Who may use Tex: user accounts, passwords, active / inactive / suspended status, forced password change, administrator-assisted password reset. | Administration → Users |
| **Core** — roles and permissions | What each person may do. Permissions (e.g. "view departments") are grouped into roles (e.g. "HR Officer"); a user holds one or more roles. Permissions are edited on each role's own page. | Administration → Roles |
| **Core** — activity log | A permanent record of sign-ins and every change made to accounts, roles, settings and Organisation data (who, what, when). | Administration → Activity Log |
| **Core** — system settings | Application-wide values. The sign-in protection limits are stored in the `settings` table (columns `id`, `name`, `value`) and edited here. The page also shows where every other value comes from. | Administration → System Settings |
| **Organisation** — company | The one legal company (Bluetex Private Limited): name, registration and tax details, address, logo, base currency, time zone and the financial-year rule (1 April–31 March). Everything else reads these values from here. | Administration → Organisation → Company |
| **Organisation** — factory locations | The physical places the company operates (Main Factory). Not the same as production sections. | … → Factory Locations |
| **Organisation** — business divisions | The parts of the business that are reported separately: **Socks (Knit)**, **Garment**, and **Shared Operations** (costs and services that belong to neither). Future modules keep sales, purchases, labour, stock, machinery, subcontracting and profit separate per division. Shared costs are never split automatically. | … → Business Divisions |
| **Organisation** — operational sections | The working areas inside a factory (Machine Room, Packing → Linking, Garment, Administration), each tied to a location and a division. | … → Operational Sections |
| **Organisation** — departments | The administrative reporting tree (Production → Knitting → Packing …). Independent of sections: a department does not have to match a section. A department with no division is shared. | … → Departments |
| **Organisation** — designations | Job titles (Machine Operator, Supervisor …). Not tied to a department. | … → Designations |
| **Organisation** — cost centres | The tree used to group costs for reporting. *Group* cost centres organise the tree; *posting* cost centres will receive transactions once accounting exists. | … → Cost Centres |
| **Organisation** — financial years | The accounting years (2026/2027 = 1 Apr 2026 – 31 Mar 2027), which one is current, and open or closed. Used to decide which year a transaction date belongs to. | Administration → System Management → Financial Years |
| **Organisation** — user access | Limits a user to chosen business divisions and/or departments. "All" = unrestricted; a restricted list that is empty means no access at all. | Administration → User Access, or the *Organisation Access* tab on a user |

### Planned (no screens yet)

Human Resources (employee master, transfers, history), Attendance and Leave, Payroll, Inventory, Purchasing ("Buying"), Selling, Manufacturing, Subcontracting, Quality, Accounting, Assets, Maintenance and Reporting. Each will plug into the same sidebar as its own workspace and will reuse the Organisation data (divisions, departments, cost centres, financial years) and the access scopes.

## 2. Recommended order of setup

Do these in order; each step uses what the previous ones created.

1. **Sign in as the Super Administrator** (created by the seeder from `TEX_ADMIN_*`), change the initial password, then remove `TEX_ADMIN_PASSWORD` from `.env`.
2. **Seed the Organisation data once** on a new database: `php artisan db:seed --class=OrganisationSeeder` (safe to repeat). It creates the company, Main Factory, the three divisions, a starting set of sections, departments, designations and cost centres, and the 2026/2027 year. Everything it creates is editable.
3. **Company** — fill in what is missing (registration number, tax references, address, telephone, email, website, logo). Check currency, time zone and the financial-year rule *before* anything else is built on them: once accounting starts they are locked.
4. **Financial years** — check 2026/2027 is current; add each following year (2027/2028 …) before its first day. Close a year only when its books are finished.
5. **Factory locations** — keep Main Factory; add a location for each additional factory or branch.
6. **Business divisions** — confirm KNIT, GARMENT and SHARED. Add one only if the business truly reports it separately.
7. **Operational sections** — adjust the factory floor structure: every section needs a location and a division; a sub-section must share its parent's.
8. **Departments** — adjust the tree (use the Tree view to check it). Leave the division blank for shared functions such as Accounts or HR.
9. **Designations** — edit the starter list and add real job titles. They can also be imported later.
10. **Cost centres** — confirm the tree and which division each belongs to. Mark parents as *Group*.
11. **Roles and permissions** — create or adjust roles on the Roles page and tick what each may do (new Organisation permissions start unticked for existing roles). Give the "view" permissions to roles that only read.
12. **Users** — create accounts, assign roles, and give each person the temporary password securely (shown once).
13. **User access** — only if someone should see just part of the business: open the user → *Organisation Access* and restrict divisions and/or departments. Leave it unrestricted for people who need everything.
14. **System settings** — review the sign-in limits; defaults are sensible.
15. **Check the Activity Log** to confirm the setup was recorded.

Business modules (HR, Inventory, …) are set up after these, in the order they are released; each will tell you what it needs from the steps above.

## 3. Good habits

* Never delete: deactivate. Tex keeps history and refuses to deactivate something while active records still depend on it.
* Change roles, not individuals: give people roles, and keep roles small and meaningful.
* Review *User Access* and the *Activity Log* whenever staff change responsibilities.
