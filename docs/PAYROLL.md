# Payroll (Phase 01.12)

Module `app/Modules/Payroll`, under **Human Resources → Payroll**. Tables `hr_payroll_*`, `hr_salary_structures`, `hr_salary_structure_lines`. Pay rates come from the employee's Compensation records; there is no second salary master.

## Workflow
1. **Payroll Processing:** pick the month (and division or employees) and *Generate*. Drafts can be regenerated.
2. Review each slip: lines with their calculation, warnings, **blockers**, cost by division.
3. *Finalise* (refused if a slip has blockers or the data changed since generation). Finalising locks attendance, leave, overtime and manual items of that period.
4. Print slips; *Record payment* with a reference.
* **Reverse** is possible only before payment; it restores advance balances. After payment, correct with a manual item in a later period.

## Inputs
Compensation, verified attendance, approved leave, approved overtime, approved manual items (earning, deduction, piece quantity, commission; entered by one person, approved by another), advances and loans, salary structures, statutory rules.

## Calculation
| Type | Basic |
|---|---|
| Monthly, Fixed contract, Mixed | the rate; prorated for joiners and leavers; no-pay for absent and unpaid-leave days |
| Daily | rate × (worked + paid leave + paid holidays) |
| Hourly | rate × (payable minutes + paid leave hours) |
| Piece rate | rate × approved quantity |
| Commission | approved commission items, plus the base as a retainer if set |

Then structure components in sequence (fixed, percentage of earlier codes, or formula), employee-specific amounts, overtime (hourly basis × multiplier × minutes), manual items, late deduction, contributions and tax, advance and loan recoveries, optional net rounding. All amounts use decimal strings, rounded half away from zero.

**Gross** = earnings. **Net** = gross − deductions. **Employer contributions** are separate. **Employer cost** = gross − no-pay − lateness + employer contributions.

**Formulas** allow numbers, the listed names, component codes calculated earlier, `+ - * /`, brackets, `min(a,b)`, `max(a,b)`. They are parsed, never executed as code.

**Component types:** earning, employee deduction, employer contribution, information only.

**Division cost** stays with the home division. Temporary work elsewhere raises a warning; allocate by hand on a draft (percentages must total 100).

## Blockers (nothing is guessed)
Period not ended; statutory contributions or income tax not decided, or the decision contradicting the active rules; late rule undecided when there are late minutes; overtime claims or manual items waiting for a decision; no compensation; rate change inside the period; working day without a record; unverified or pending attendance; attendance thresholds not configured; missing proration, divisor or holiday setting; overtime without multiplier or needing review; EPF status unrecorded when a rule needs it; no piece quantity or commission; negative net.

## Configuration (all empty by default)
Statutory contributions and income tax (apply / confirmed not applicable), cycle start day, value of one day (calendar or fixed days), hours per day, overtime divisor, holiday pay for daily-rated, late deduction, net rounding. **Contribution and tax rules** are dated, inactive until activated, and need a note saying where the rate was verified. **No statutory rate is seeded.**

## Not included
General ledger posting, bank files, statutory returns, automatic proration of a mid-period rate change, off-cycle or bonus runs.
