# HR Go-Live Readiness — January 2027

Version 0.7.0, audited 30 December 2026.

## Decision
**NOT READY for live January payroll.** The software can run the workflow and is tested with synthetic data. What is missing is company data and company decisions (sections 6–8). Payroll is built to refuse finalisation until they are supplied.

Recommended: from 1 January record attendance and leave in Tex **in parallel** with the current method; run January payroll in Tex as a trial and compare it slip by slip; pay from Tex only after it agrees.

## 1. Completed implementation
- Employee, shift, check-in (manual and CSV), attendance processing and verification, leave, overtime, payroll, salary slip and reports (existing; not rebuilt).
- 0.7.0: no fixed administrator password; revised HR dashboards; new payroll blockers; a lock-order fix for concurrent finalisation; a fix for a crash when an employee had no salary assignment.

## 2. Automated test results
Full PHPUnit suite on `tex_erp_test`, 30 December 2026: **475 tests, 475 passed, 2,575 assertions, 0 failures, 0 errors, 0 skipped**, in about 27 minutes (`php artisan test`).

An earlier run the same day had 3 failures: tests still expecting the previous dashboard titles. They were updated to the new titles before this run.

Additional checks:
- Two real processes finalising at once (`PayrollConcurrencyTest`): one run is finalised once; two periods sharing one advance never recover more than its balance.
- Expected amounts recalculated by hand for a 31-day month, 60,000 monthly, one unpaid day, two overtime hours at 1.5 on a 240-hour divisor, 8% / 12% on basic less no-pay, 4,000 advance instalment: no-pay 1,935.48, overtime 750.00, employee 4,645.16, employer 6,967.74, net 50,169.36. The salary slip shows the same. (All rates are test values, not statutory facts.)
- Pint passes; the production frontend build succeeds.

## 3. Browser verification
Chrome (Playwright), synthetic data on a scratch database with the server clock set to 31 March 2027; desktop 1366 px and phone 390 px, light and dark. Visited: the six HR dashboards, leave (requests, balances, configuration), overtime, payroll (processing, run, slips, printable slip, structures, advances, configuration), attendance, processing, employees, four reports and the Reports page. Result: no JavaScript errors, no failed requests, no page-level horizontal overflow (two configuration pages overflowed on phones and were fixed).

Not checked: browsers other than Chrome, a real phone, the printed page on paper, form submission by hand on each page (covered by component tests only), the owner's own account.

## 4. Database results
There are no alter migrations (owner rule): every column is in the create migration of its table. A clean install on a scratch MySQL 8.0 database was compared with `tex_erp` (columns, indexes, foreign keys): 1,502 items, 0 differences (rechecked after the upgrade migration was removed; the full test suite above ran before that).

`php artisan migrate` does not add columns to tables that already exist. A database created from older migrations must be backed up and patched by a one-off additive script; none is kept in the repository. Never `migrate:fresh`, `reset` or `rollback` on a database with data. After patching, run `php artisan db:seed --class=PermissionSeeder` and `--class=LeaveSeeder`.

`tex_erp` already has the current schema. A backup taken on 30 December is in `C:\Users\aaliy\texerp-backups\`.

Attendance days processed before the day-fraction columns were added have zero in them. Reprocess those days before payroll.

## 5. Known limitations
- A salary rate change inside a payroll month blocks the slip; date changes at the start of a period.
- No general ledger posting, bank file, statutory returns, off-cycle or bonus runs.
- Temporary work in another division does not move cost automatically; allocate by hand on the draft.
- No biometric device connection. Check-ins are entered by hand or imported from CSV.
- Someone must confirm "source data complete through" a date before an absence is recorded.
- A day with time outside the shift creates overtime only when **Detect overtime** is run. Run it for the whole period before payroll; payroll cannot tell that it was not run.
- Employees who are inactive or suspended with no last working date are left out of generation. The Payroll dashboard counts them.
- Draft attendance and exception counts on dashboards are across all dates.
- Docker image never built (Docker is not installed on the development machine).
- The test suite is slow on this machine (see section 2).

## 6. Required configuration
| Where | What | State in `tex_erp` on 30 Dec |
|---|---|---|
| Roles | Grant `hr.*`, `attendance.*`, `leave.*`, `overtime.*`, `payroll.*` to real roles; two different people for enter and approve | none granted |
| Working Time Rules | Punch and hours method (without them nothing can be classified) | 3 rules, none set |
| Working Time Rules | Full day, half day, absent thresholds (payroll blocks without) | 3 rules, none set |
| Holiday Lists | 2027 public and company holidays | 1 holiday entered |
| Leave types | Pay treatment (leave cannot be approved without) and entitlement | 4 without pay treatment, 5 without entitlement |
| Overtime Rules | Categories and rate multipliers | check |
| Payroll Configuration | Day value, hours per day, overtime divisor, late rule, daily-rated holiday pay, rounding, cycle day | none set |
| Payroll Configuration | **Statutory contributions** and **income tax**: "apply" (then add verified rules) or "confirmed not applicable" | neither decided |

## 7. Outstanding business decisions
1. Which contributions apply (for example EPF/ETF), their rates, base components and effective date, verified against the official source.
2. Whether income tax is deducted from salaries, and the verified slabs.
3. How one day and one hour of a monthly salary are valued; the overtime divisor and multipliers.
4. Late and early-exit deduction: none, or per minute.
5. Attendance thresholds and grace periods.
6. Leave entitlements, accrual, carry-forward and pay treatment.
7. Whether holidays are paid to daily-rated employees.
8. Who verifies attendance and who finalises payroll.

## 8. Data preparation checklist
- [ ] **Check the employee list.** `tex_erp` holds 5 employees and no salary or bank records; the 01.07a note in PROGRESS.md records 14 employees, 13 salaries and 12 bank accounts. Confirm which is right and re-enter what is missing.
- [ ] Every employee: joining date, division, department, employment category.
- [ ] Salary assignment (calculation type and rate) effective on or before 1 January.
- [ ] EPF status recorded (registered with number, or confirmed not registered).
- [ ] Bank details.
- [ ] Shift assignment (5 exist).
- [ ] Device / attendance identifiers if check-ins are imported.
- [ ] Opening leave balances; open advances and loans with remaining balance.

## 9. January payroll testing instructions
1. Complete sections 6 and 8. **HR → HR Configuration** shows setup readiness.
2. During January: enter or import check-ins; record and approve leave.
3. Weekly: **Attendance Processing** → process; clear exceptions and corrections; verify.
4. After 31 January: confirm source data complete through 1 February (later for night shifts); process; **Detect overtime** for 1–31 January; approve or reject every claim; approve or cancel every manual item; verify all days.
5. **HR → Payroll**: the readiness list should show zeros.
6. **Payroll Processing** → Generate 2027-01. Resolve every blocker, then generate again.
7. Compare each draft slip with the current payroll method. Do not finalise until they agree.
8. Finalise (locks January attendance, leave, overtime and items). Print slips; check the Payroll Register and by-division reports.
9. If something is wrong and nothing is paid: **Reverse**, correct, generate and finalise again. After recording payment, correct with an item in a later period.

## 10. Production readiness
| Area | State |
|---|---|
| Software workflow | Ready for parallel run |
| Database | Ready for a clean install; older databases need patching by script |
| Security | Ready to provision: set `TEX_ADMIN_PASSWORD` or use the printed one-time password. Existing accounts are unchanged; if any still uses the old public password, change it |
| Company configuration and data | **Not ready** |
| Deployment (Docker/Coolify, scheduler `php artisan schedule:run`, backups) | **Not verified** |
| **Live payroll** | **Not ready** |
