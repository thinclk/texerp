# Leave and Overtime (Phases 01.10–01.11)

Modules `app/Modules/Leave` and `app/Modules/Overtime`, under **Human Resources → Leave & Overtime**. Tables `hr_leave_*`, `hr_overtime_*`.

## Leave
* **Types** are configuration with dated policy versions: pay treatment (paid / unpaid / partly), half days, document, balance and negative-balance rules, whether off days count, eligibility (category, employment type, service months), entitlement, annual or monthly accrual, carry-forward and expiry. `LeaveSeeder` creates names only; only No-Pay has a pay treatment.
* The first real policy of a type applies to all dates. Later changes apply from the day they are saved.
* **Balances** are a ledger (opening, allocation, adjustment, consumption, restoration, carry-forward, expiry). Grants, consumption and year close happen once. *Grant*, *Close year* and *Expire carried* are run by a person; nothing is scheduled.
* **Workflow:** Draft → Submitted → Approved | Rejected; Draft/Submitted → Withdrawn; Approved → Cancelled (balance restored). Self-approval is refused unless enabled in Leave Configuration. Pending requests reserve balance.
* **Days** come from the planned schedule: weekly offs and holidays are not counted unless the type says so. One request cannot cross two leave years.
* Approval is refused while the pay treatment is undecided, when attendance in the period is verified (reopen it first) or payroll is finalised.
* **Attendance:** approval and cancellation reprocess the days. A day without punches stays *Pending*, not Absent, until source data is confirmed complete.
* The leave year starts on 01-01 unless changed. This is a system default, not a confirmed policy.

## Overtime
* **Detect** turns processed attendance into claims (before shift, after shift, rest day, holiday), one per employee, day and category. At most 62 days per run. Re-running changes only untouched claims.
* **Workflow:** Detected → Reviewed → Submitted → Approved | Rejected; Cancelled. Detected, requested and approved minutes are stored separately. Adjusting or approving less needs a reason. Nobody approves their own claim or one they submitted.
* **Rules** are dated: category, division, employment type, grace, minimum, rounding, daily maximum, rate multiplier. The most specific, then latest, rule wins. The approval steps apply to every claim.
* Attendance changed after a claim flags it *needs review*; payroll refuses it until reviewed.
* A claim without a confirmed multiplier can be approved but blocks payroll. Unapproved time is never paid.

## Before first use
Set leave types (pay treatment, entitlement) and balances; set Working Time Rule overtime flags; create overtime rules with multipliers; grant `leave.*` and `overtime.*` permissions.

## Limitations
No holiday-pay or statutory leave rules, no automatic accrual or expiry job, no leave encashment, no employee portal beyond own requests (`leave.self.use`).
