# Shifts, scheduling and holidays (Phase 01.08)

Lives in the HR module; pages are under **Human Resources → Time & Scheduling**. It describes what is **planned**. Nothing here records or implies attendance.

## 1. Configuration

| Page | What it holds |
|---|---|
| Shift Types | code, name, start, end, working time rule, optional expected ordinary minutes, breaks, active flag. End at or before start = next day. |
| Working Time Rules | late / early grace, check-in / check-out recognition windows, optional ordinary, full-day, half-day and absent thresholds, punch and hour-calculation method, overtime identification flags, approval flag |
| Working Calendars | weekly working days, optional default shift, assignments to divisions / departments / employees. One calendar is the company default. |
| Holiday Lists | dated entries: public, company, weekly off, or working-day exception; optionally limited to one calendar |

Seeded (`SchedulingSeeder`): General 08:00–18:00 (grace 10 / 5), Day 08:00–18:00 (10 / 10), Night 20:00–08:00 (10 / 10), windows 60 before and 120 after; paid breaks 15 + 30 + 15 on General and Day (duration only); calendar `STANDARD` Monday–Saturday. **Left unset on purpose:** break start times, night-shift breaks, ordinary hours, thresholds, punch and hour methods, overtime identification. No holidays are seeded.

**Breaks:** duration only, or start and end (both), inside the shift (overnight aware), not overlapping, duration matching the times. Summaries: gross, total, paid, unpaid, net productive (gross − all breaks), excluding unpaid (gross − unpaid). Paid breaks are never subtracted from payable time.

## 2. History rules
* Shift times, breaks and rule values are stored as **dated versions** (`hr_shift_type_versions`); the weekly pattern and default shift of a calendar likewise. While a shift has not applied to any earlier day, editing simply replaces its definition; afterwards a change applies **from today**.
* Assignments are effective-dated. The first assignment of an employee may be backdated (initial data entry); once there is a history, a change cannot start in the past. An open-ended earlier assignment is closed the day before a new one; any other overlap is refused. Cancelling a planned change restores the previous assignment.
* Roster entries are for today or later. Revising supersedes the old entry, cancelling marks it cancelled; neither is deleted.
* Past holidays cannot be removed; adding or editing a past date needs a reason, which is audited. A list with past entries cannot be deactivated.

## 3. ScheduleResolver
`App\Modules\HR\Services\ScheduleResolver::resolve($employee, $date)` / `resolveRange($employees, $from, $to)` returns `ResolvedSchedule`.

**Shift precedence:** 1. roster entry for the date (shift or rest) → 2. the employee's effective shift assignment → 3. the calendar's default shift → 4. unassigned.

**Calendar precedence:** 1. employee calendar assignment, then the calendar chosen on the shift assignment → 2. department → 3. division → 4. company default.

**Holiday status** is separate from the shift: the calendar's weekly pattern, then active holiday-list entries for the date (an entry for that calendar beats a general one; then public > company > weekly off > working day). The same date in two lists is counted once.

| Status | Meaning |
|---|---|
| working | working day with a shift |
| holiday_work | explicitly rostered on a weekly off or holiday; `holidayType` keeps the classification |
| weekly_off / public_holiday / company_holiday | non-working, nothing rostered (a default shift does not apply) |
| rest_day | rostered rest on a working day |
| unassigned | working day, no shift configured |
| not_employed | before joining or after the last working date |

The result also carries the calendar and its source, shift id/code/name, start and end datetimes (Asia/Colombo), gross, paid and unpaid break minutes, expected ordinary minutes, the rule values and `source` (`override`, `assignment`, `calendar_default`, `none`). An overnight shift belongs to the date it **starts** on; `startsAt` / `endsAt` hold the real moments.

**Collisions:** a roster or assignment change is refused if it makes a shift overlap the previous or next day's shift. Back-to-back shifts (end equals start) are allowed: no minimum rest period has been confirmed.

## 4. Rostering
Roster page: week and month, previous / next / today, search, filters (division, department, section, shift). Click a cell for a single-day override; tick employees to schedule a date range on chosen weekdays (manual day/night rotation or rest days) or to copy rostered entries to a later period. Copying never creates holiday work: such entries are skipped and counted.

## 5. For Attendance, Overtime and Payroll
* Ask the resolver; do not read the assignment or roster tables directly.
* Match a punch to a shift with `checkInOpensAt()` … `checkOutClosesAt()`. These are **recognition windows**, not grace periods and not approved overtime. For a night shift the punch-out belongs to the previous calendar day.
* Apply grace and thresholds from `rules`; a `null` value means "not decided", not zero.
* `holiday_work` identifies potential holiday overtime; it is not proof of attendance or approval. A holiday boundary inside an overnight shift must be computed from the datetimes.
* The resolver does not authorise. Callers pass employees already limited by `Employee::visibleTo()`.
* Store what was applied on each processed attendance record, so later corrections do not alter approved results.

## 6. Entering the 2027 holidays
The existing export (75 holiday and weekly-off entries) is **not** imported. When the owner approves the entries: create the list (1 Jan – 31 Dec 2027), use **Add several** with lines `YYYY-MM-DD, type, description`, or **Generate weekly offs** first and add only the holidays.

## 7. Limitations
* Department and division calendars are resolved from the employee's **current** home assignment, so a transfer also changes how past dates of those calendars resolve. Attendance should store its result.
* A holiday added after someone was rostered on that date turns the entry into holiday work.
* No automated rotation, minimum-rest rule, attendance or overtime calculation.
