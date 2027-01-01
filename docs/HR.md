# Human Resources (Phase 01.06 + 01.07, version 0.4.0)

HR master data, employee management and the employment lifecycle. Code: `app/Modules/HR`. Workspace "Human Resources" (`/hr`, management overview) with sub-workspaces Employee Lifecycle (`/workspace/hr-lifecycle`), Shifts & Attendance (`/workspace/hr-time`) and HR Configuration (`/workspace/hr-config`).
Business rules live in Actions/Services; Livewire pages only bind state and call them (so a future REST API / React frontend reuses them unchanged).

## 1. Concepts that are modelled separately (never inferred from one another)

| Concept | Where | Values |
|---|---|---|
| Employment **category** | `hr_employees.employment_category` | `temporary`, `permanent` |
| EPF registration | `hr_employee_epf` (+ flag `hr_employees.epf_registered`) | `registered`, `not_registered` |
| Employment **type** | master `hr_employment_types` | Full-time, Part-time, Contract, Probation, Temporary, Apprentice, Intern, Piecework, Commission (editable) |
| Salary calculation type | master `hr_salary_calculation_types`, per compensation period | Monthly, Daily, Hourly, Piece Rate, Commission, Fixed Contract, Mixed (editable) |
| Employment **status** | `hr_employees.status` | `active`, `inactive`, `suspended`, `resigned`, `terminated`, `retired` |
| Employee **code** | `hr_employees.employee_code` + `hr_employee_codes` | e.g. `HR-EMP-T-00001`, `HR-EMP-00001` |
| Employee **number** | `hr_employees.employee_number` | free, unique, optional |
| EPF **membership number** | `hr_employee_epf.membership_number` (string) | `001`, `031` |
| Attendance / biometric id | `hr_employee_device_ids` | several per employee |
| Internal identity | `hr_employees.id` | immutable; everything references it |
| Temporary **assignment** (work elsewhere) | `hr_temporary_assignments` | unrelated to the Temporary *category* |

Statutory eligibility is **never** derived from category, confirmation or numbering. No contribution formulas exist yet.

## 2. Numbering (`NumberingService`, table `hr_numbering_series`)
Three series per company: `temporary_employee` (default `HR-EMP-T-` + 5 digits), `permanent_employee` (`HR-EMP-` + 5), `epf_number` (no prefix, 3 digits). Prefix, width and next number are editable (HR → Numbering Series, `hr.numbering.update`). **Set the real starting numbers before entering existing staff**; the defaults start at 1 and are only examples.

* `next()` runs in a transaction, locks the series row (`SELECT … FOR UPDATE`), then skips any number that was **ever** used (checked against `hr_employee_codes` / EPF tables) before consuming one. A stale counter, a manual entry or two simultaneous requests therefore cannot hand out the same number; the unique indexes `(company_id, code)` and `(company_id, membership_number)` are the last line of defence (a violation becomes a friendly validation error).
* Manual entry (`hr.employees.assign-code`): the code is accepted if it was never used. If it belongs to a series (same prefix, ≥ width digits) and is ≥ the counter, the counter moves to `number + 1`. Lower numbers never move it back.
* Leading zeros: numbers are strings padded to the width (`001`). `hr_employee_epf.membership_number` is `varchar`.
* **EPF numbers are only suggested.** The suggestion (`peek`) never consumes the counter; the counter moves only when a person records a number. A generated number is not proof of official registration.
* Codes are never reused: `hr_employee_codes` keeps every code ever held (current + ended); the unique index covers both.

Shifts, calendars, holidays and rostering: **docs/SCHEDULING.md**.

## 3. Creating employees (`CreateEmployee`)
Two explicit modes:
1. **New hire** (default; only needs `hr.employees.create`): always `temporary`; temporary code generated; `expected_confirmation_date = date_of_joining + N calendar months` (HR Settings, default 6, `addMonthsNoOverflow`, so 31 Aug → 28 Feb); optionally another date + reason (`hr.confirmations.extend`). Timeline gets "Joined…". No user account is created.
On the page a new record is a new hire unless **This is an existing employee** is ticked. The page does not currently ask for a confirmation date, expected confirmation date or passport number (the Action still accepts them). Contract dates show only for employment types with `has_contract_period`.

2. **Existing employee** (`hr.employees.enter-existing`): category temporary/permanent, status, existing code (`hr.employees.assign-code`), employee number, historical joining and confirmation dates, EPF number (`hr.epf.manage`). **No history events are created** (no artificial "joined"/"confirmed" entries); only the code row and, if given, the EPF record.

Required: first name, joining date, business division, department, employment type. Everything else is optional (existing staff with gaps can be entered). Personal fields need `hr.personal.update`. Division/department must lie inside the actor's access scope.

## 4. Confirmation lifecycle
* Nothing is automatic. A passed expected date only shows the employee as **overdue** (Employment Confirmations page, dashboard, list filter).
* **Confirm** (`ConfirmEmployment`, `hr.confirmations.confirm`): temporary → permanent on the *same row*. Effective date ≥ joining date and ≤ today. A permanent code is issued from the permanent series or an authorised, never-used code is accepted. The temporary code is ended (`is_current=false`, `ended_on`) but stays searchable. Joining date, `id`, employee number, device ids, user link, EPF, compensation, documents, transfers and history are untouched. Audit event `hr.employee.confirmed` (old/new category and code) and timeline entry.
* **Extend / adjust** (`ExtendConfirmationPeriod`, `hr.confirmations.extend`): new expected date + required reason; later dates count as an extension (`confirmation_extensions`), earlier ones are recorded as an adjustment.
* The reminder window (`hr_confirmation_reminder_days`, default 30) defines **approaching**. Overdue = expected date before today.

## 5. EPF (`SaveEpfRegistration`, `hr.epf.manage`; viewing `hr.epf.view`)
Current record per employee (`hr_employee_epf`) + append-only `hr_employee_epf_history`. Works for temporary and permanent employees at any time. Changes **only** the EPF record and the `epf_registered` flag. The number must be unique in the company and must not have been held by another employee (history is checked too). Neither audit log nor timeline contains the number.

## 6. Pay and banking
* `hr_compensation_assignments` (effective-dated; no overlap; `base_rate decimal(18,4)` = basic salary / daily / hourly / piece rate; the old ERP "CTC" = basic salary) + `hr_compensation_components` (allowances/deductions from the `hr_salary_components` master; the Basic Salary component is flagged `is_basic` and is *the base amount*, not a line). A new open-ended revision closes the previous **open** period the day before; any other overlap is refused; earlier rows are never edited otherwise. Needs a reason when revising. Amounts never reach the audit log or timeline. No payroll maths.
* `hr_employee_banking`: account number, IBAN, ETF reference, tax id are encrypted (`encrypted` cast, `APP_KEY`), hidden from serialisation, shown masked, and are **write-only** in the UI (blank keeps; "erase" clears). Audit records only the names of changed fields.

## 7. Transfers and temporary assignments
* `TransferEmployee`: blank target = unchanged; resulting state is validated as a whole (section must belong to the division and location; department shared or in the division; manager no self/loop). Dated ≤ today → applied at once; future → `pending`. `ApplyDueTransfers` / `php artisan hr:apply-transfers` (scheduled daily 00:10; run it from the OS scheduler `php artisan schedule:run` every minute) applies pending ones whose date has arrived; the transfer row is locked and only `pending` is applied, so it is idempotent. `from_*` is a snapshot taken at the moment of the move.
* `CreateTemporaryAssignment`: never touches the employee row; overlapping non-cancelled assignments are refused (adjacent ones are fine); upcoming → cancel, current → ended now, ended = history. `division_id` is the division future labour costing will use (not implemented).

## 8. Documents
Private disk (`local`, `storage/app/private/hr/employee-documents/{employee}/{uuid}.ext`). Allowed: pdf, jpg, jpeg, png, doc, docx up to 10 MB (`config/tex.php` `hr.*`). Every download goes through `hr.documents.download`, which checks `hr.documents.view` **and** the employee's scope, and writes an audit entry. Replacing keeps the old file (`is_current=false`, `replaces_id`). No public URL exists.

## 9. Access control
Every Action calls `EmployeeAccess::ensure(actor, permission, employee)`: the named permission **and** the actor's division/department scope. Queries use `Employee::visibleTo($user)` (NULL division/department never passes). The UI hides what a user may not use but is never the enforcement. Compensation, banking, EPF, personal information and documents each have their own permission, their own Livewire component that re-authorises on every request, and are filtered out of the timeline, dashboard and list for users without it.

## 10. Employee schema reference (for data population)
All tables are InnoDB, utf8mb4. `*` = required.

**`hr_employees`** (soft-deletes; never hard-delete)
`id`*, `company_id`* → companies, `employee_code`* (unique string ≤ 40), `employee_number` (unique), `salutation`, `first_name`*, `middle_name`, `last_name`, `display_name`* (first+middle+last), `preferred_name`, `photo_path`, `gender` (male/female/other), `date_of_birth`, `nic_number` (unique per company when set), `passport_number`, `nationality`, `marital_status` (single/married/divorced/widowed/separated), `blood_group` (A+ … O-), `mobile`, `alternative_phone`, `personal_email`, `company_email`, `current_address`, `permanent_address`, `location_id` → locations, `division_id`* → business_divisions, `section_id` → operational_sections (must belong to the division and location), `department_id`* → departments (division null or equal), `designation_id` → designations, `grade_id` → hr_employee_grades, `employment_category`* (`temporary`|`permanent`), `employment_type_id`* → hr_employment_types, `status`* (default `active`), `epf_registered`* (bool, default 0; keep consistent with `hr_employee_epf`), `reporting_manager_id` → hr_employees (no self/loop), `date_of_joining`*, `expected_confirmation_date` (temporary only), `confirmation_date`, `confirmation_extensions`* (default 0), `contract_start_date`, `contract_end_date`, `resignation_date`, `last_working_date`, `leaving_reason`, `user_id` → users (unique, optional), `created_by`/`updated_by` → users, timestamps, `deleted_at`.
**`hr_employee_codes`**: `company_id`*, `employee_id`*, `code`* (unique per company, forever), `series_key` (`temporary_employee`/`permanent_employee`/null), `is_current`* (exactly one true per employee), `assigned_on`*, `ended_on`, `reason`, `assigned_by`. Every employee needs a current row equal to `hr_employees.employee_code`.
**`hr_employee_epf`**: `company_id`*, `employee_id`* (unique), `status`* (`registered`/`not_registered`), `membership_number` (string; unique per company), `effective_date`, `notes`. **`hr_employee_epf_history`**: same columns + `recorded_by`, append-only.
**`hr_employee_emergency_contacts`**: `employee_id`*, `name`*, `relationship`, `phone`*, `alternative_phone`. **`hr_employee_device_ids`**: `employee_id`*, `device_label`* (default `default`), `identifier`* (unique with label), `is_primary`.
**`hr_employee_background_entries`**: `employee_id`*, `kind`* (internal/previous_employment/education/skill/certification), `title`*, `organisation`, `from_date`, `to_date`, `details`.
**`hr_employee_events`** (business timeline): `employee_id`*, `event_type`*, `visibility`* (general/epf/compensation), `effective_date`*, `summary`*, `details` json, `recorded_by`. Do not back-fill for existing staff unless you want them on the timeline.
**`hr_compensation_assignments`**: `employee_id`*, `salary_calculation_type_id`*, `currency_code`* (LKR), `base_rate`* decimal(18,4), `effective_from`*, `effective_to` (null = open), `revision_reason`, `notes`, `created_by`; periods of one employee must not overlap. **`hr_compensation_components`**: `assignment_id`*, `salary_component_id`*, `amount`* decimal(18,2), unique per assignment.
**`hr_employee_banking`**: `employee_id`* (unique), `payment_method` (bank_transfer/cash/cheque), `bank_name`, `bank_branch`, `account_holder_name`; `account_number`, `iban`, `etf_reference`, `tax_id` are **encrypted** — load them through the application (Action / Eloquent), never as plain SQL.
**`hr_employee_transfers`**: `employee_id`*, `effective_date`*, `status`* (pending/applied/cancelled), `from_*`/`to_*` for location, division, section, department, designation, manager, `reason`, `created_by`, `applied_at`.
**`hr_temporary_assignments`**: `employee_id`*, `division_id`*, `location_id`, `section_id`, `department_id`, `starts_at`*, `ends_at`, `reason`, `status`* (active/cancelled), `notes`.
**`hr_employee_documents`**: `employee_id`*, `document_type_id`*, `title`*, `file_path`*, `original_name`*, `mime_type`*, `size_bytes`*, `sha256`*, `issue_date`, `expiry_date`, `notes`, `is_current`*, `replaces_id`, `uploaded_by`.
**Masters** (`hr_employment_types`, `hr_salary_calculation_types`, `hr_employee_grades`, `hr_document_types`, `hr_salary_components`): `code`* unique, `name`* unique, `description`, `is_active`; employment types add `has_contract_period` (bool, default 0); components add `classification`* (`earning`/`deduction`) and `is_basic`. **`hr_numbering_series`**: `company_id`*, `series_key`*, `prefix`, `digits`*, `next_number`*.

## 10a. EPF state: "not recorded" vs "Not Registered"
`hr_employees.epf_registered` and the EPF record answer different questions. **No `hr_employee_epf` row = EPF status not recorded / unverified** (shown as "EPF not recorded"). A row with `status = not_registered` is an explicit, confirmed non-registration. Never create a `not_registered` row just because a number is missing. Existing-employee entry with a blank EPF status creates no row.

## 11. Populating real employee data (after schema verification)
1. Create the **grades** the business actually uses (HR → Employee Grades) and review the seeded masters.
2. Set the **numbering counters** to the real next numbers (HR → Numbering Series). Entering an existing code/EPF number also moves its counter forward automatically.
3. Enter people through **New Employee → Existing employee** (one by one, with the right permissions: `hr.employees.enter-existing`, `hr.employees.assign-code`, `hr.epf.manage`, `hr.personal.update`). This validates codes, EPF numbers, organisation relationships and scope, keeps code history correct and writes encrypted fields properly.
4. For bulk loads use a script that calls `App\Modules\HR\Actions\CreateEmployee` (mode `existing`) per row, then `SaveCompensation` / `SaveBanking` — not raw SQL into `hr_employees`, because the code history, EPF record, counters and encryption would be bypassed. If SQL is unavoidable, follow section 10 exactly (one current `hr_employee_codes` row per employee, `epf_registered` matching `hr_employee_epf`, banking secrets must be encrypted by the application).
5. Do not commit real employee data. Keep import files outside the repository.
6. Run `php artisan hr:apply-transfers` from the scheduler (`* * * * * php artisan schedule:run`).

## Device identifiers and attendance (01.09)
Identifiers entered on the employee are general ones; device-specific mappings are managed on each attendance device. See docs/ATTENDANCE.md §2.

## Dependent modules
Leave and Overtime: docs/LEAVE_OVERTIME.md. Payroll: docs/PAYROLL.md. Reports: docs/REPORTS.md. Payroll reads Compensation from this module.

## Importing employees
Employees > ⋯ > Import from Excel (needs `hr.employees.create` and `hr.employees.enter-existing`; personal, code and EPF columns need their own permissions). Download the Excel or CSV template, fill it in and upload .xlsx (first sheet) or CSV. Rows are entered as existing employees through `CreateEmployee`; one error saves nothing. Divisions, departments and other lists are matched by code or name and must exist first. A reporting manager, salary and bank details are not imported. At most 1,000 rows. The Excel template formats every column as Text, so leading zeros in NIC, phone and code columns survive; a CSV edited in Excel can lose them.
