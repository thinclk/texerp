# Database Schema

Engine MySQL, InnoDB, utf8mb4 / utf8mb4_unicode_ci. Local dev database: `tex_erp`.

## Current tables (Phase 01.01)
Standard Laravel initialisation migrations only:
- `users`, `password_reset_tokens`, `sessions`
- `cache`, `cache_locks`
- `jobs`, `job_batches`, `failed_jobs`
- `migrations`

No business tables exist yet. Spatie Permission migrations are **not** published yet (Phase 01.04).

## Conventions
See ARCHITECTURE.md → Naming. Money as `decimal(18,2)`; quantities `decimal(18,4)`; every business table has `created_at/updated_at`, and `created_by/updated_by` where audit requires. Division is a first-class dimension on transactional tables (Phase 01.05).

## Phase 01.02–01.04 additions
(Folded into the original create migrations: `0001_01_01_000000_create_users_table`, the Spatie tables migration and `…create_audit_logs_table`.)

### `users` (columns added to the create migration)
`id`, `name`, `username` (unique, ≤64, lower-case, no `@`), `email` (nullable, unique when present), `email_verified_at`, `password`, `avatar_path` (private disk), `status` (`active|inactive|suspended`, default active, indexed), `must_change_password` (bool), `last_login_at`, `sessions_revoked_at` (nullable; sessions issued before it are invalid; added by migration `2026_12_23_230000`), `preferred_theme` (`light|dark|system`), `preferred_locale` (nullable), `remember_token`, timestamps. Hidden when serialised: `password`, `remember_token`, `avatar_path`. No soft deletes — deactivate instead of delete.

### Spatie tables (`2026_12_23_195329`)
`permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions`. `roles` additionally has `description` and `is_protected`. Guard `web`.

### `audit_logs`
`id`, `user_id` (nullable FK → users, `nullOnDelete`), `event` (indexed), `entity_type`, `entity_id`, `entity_label`, `old_values` JSON, `new_values` JSON, `ip_address`, `user_agent`, `created_at` (indexed). Index `(entity_type, entity_id)`. Append-only (no `updated_at`).

## Phase 01.05 Organisation (migrations `2026_12_24_1000xx`–`1003xx`)
`companies` (code unique, currency_code, timezone, fy_start_month/day, is_active, accounting_locked_at, logo_path) · `locations` (company, code, name, type…; unique company+code) · `business_divisions` (company, code, name, classification; unique company+code) · `operational_sections` (company, location, division, parent_id→self; unique company+code) · `departments` (company, parent_id→self, division_id null=shared, legacy_identifier; unique company+code) · `designations` (code, name unique) · `cost_centres` (company, parent_id→self, division_id null, is_group; unique company+code) · `financial_years` (company, name, start_date, end_date, is_current, is_closed; unique company+name) · `user_access_scopes` (user_id unique, division_mode, department_mode: `all`|`restricted`) · `user_divisions(user_id, division_id)` · `user_departments(user_id, department_id)`. All foreign keys RESTRICT (history preserved); the user pivots cascade with the user. Overlap and one-current-year rules are enforced in `SaveFinancialYear` inside a transaction.

## `settings` (migration `2026_12_24_110000`)
`id`, `name` (unique, ≤100), `value` (text, nullable). Read/written only through `Core\Services\Settings`; a name with no row falls back to config/tex.php. Current names: `auth_max_login_attempts`, `auth_max_attempts_per_account`, `auth_max_attempts_per_ip`, `auth_lockout_seconds`. Company details are NOT here; they live in `companies`.

## Phase 01.06–01.07 HR (migrations `2026_12_24_2000xx`–`2007xx`)
`hr_employment_types`, `hr_salary_calculation_types`, `hr_employee_grades`, `hr_document_types`, `hr_salary_components`, `hr_numbering_series`, `hr_employees` (soft deletes), `hr_employee_codes`, `hr_employee_emergency_contacts`, `hr_employee_device_ids`, `hr_employee_background_entries`, `hr_employee_epf`, `hr_employee_epf_history`, `hr_employee_events`, `hr_compensation_assignments`, `hr_compensation_components`, `hr_employee_banking`, `hr_employee_transfers`, `hr_temporary_assignments`, `hr_employee_documents`.

Scheduling (docs/SCHEDULING.md): `hr_working_time_rules`, `hr_shift_types` → rule; `hr_shift_type_breaks`, `hr_shift_type_versions` (unique shift + date) → shift; `hr_working_calendars`, `hr_working_calendar_versions` (unique calendar + date, optional default shift); `hr_holiday_lists`, `hr_holidays` (unique list + date + calendar_key); `hr_calendar_assignments` → calendar and one of division / department / employee; `hr_shift_assignments` → employee, shift, optional calendar; `hr_roster_entries` → employee, optional shift (unique employee + `active_date`, so one live entry per day).

Column-by-column reference, required fields, enums and the rules for populating them: **docs/HR.md §10**. All foreign keys are `RESTRICT` (history is never silently removed); money is `decimal` (base rate 18,4; component amounts 18,2); `hr_employees.user_id` is unique; codes are unique per company forever.

## Attendance (01.09)
`hr_attendance_devices`, `hr_attendance_imports`, `hr_attendance_punches` (unique `fingerprint`), `hr_attendance_records` (unique employee + date), `hr_attendance_record_revisions`, `hr_attendance_exceptions` (unique `dedupe_key`), `hr_attendance_corrections`, `hr_attendance_processing_runs`.
`hr_employee_device_ids` has `attendance_device_id`, `is_active`, `effective_from`, `effective_to`, `active_identifier`; unique is (`device_label`, `active_identifier`). `hr_working_time_rules` has `deduct_unpaid_breaks`; `hr_attendance_records` has `payable_minutes`, `worked_days`, `leave_days`, `paid_leave_days`, `absent_days`. See docs/ATTENDANCE.md.

**No alter migrations:** columns live in the create migration of their table.

## Leave, Overtime, Payroll (01.10–01.12, migrations `2026_12_26_200000`–`400000`)
`hr_leave_types`, `hr_leave_type_versions`, `hr_leave_requests`, `hr_leave_days`, `hr_leave_transactions` (unique `dedupe_key`); `hr_overtime_rules`, `hr_overtime_claims` (unique employee + date + category), `hr_overtime_events`; `hr_salary_structures` (created with compensation), `hr_salary_structure_lines`, `hr_payroll_statutory_rules`, `hr_payroll_runs`, `hr_payroll_slips` (unique `active_key`), `hr_payroll_slip_lines`, `hr_payroll_slip_allocations`, `hr_payroll_inputs`, `hr_payroll_loans`, `hr_payroll_loan_entries`. `hr_salary_components` has `prorate`; `hr_compensation_assignments` has `salary_structure_id`.

## Existing databases
There are no alter migrations, and `php artisan migrate` does not add columns to tables that already exist. Back up, then add them with a one-off additive script.
