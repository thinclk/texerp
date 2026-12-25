# Attendance (Phase 01.09)

Module `app/Modules/Attendance`; pages under **Human Resources → Attendance**. Tables `hr_attendance_*`. It records and interprets attendance. It does **not** calculate pay, deductions or approved overtime, and it does **not** connect to any physical device.

## 1. Records kept
| What | Table | Rule |
|---|---|---|
| Raw check-ins | `hr_attendance_punches` | immutable event; only employee match and status change; never deleted |
| Upload history | `hr_attendance_imports` | totals per file |
| Daily attendance | `hr_attendance_records` | one per employee and date (the date the shift **starts**) |
| Revisions | `hr_attendance_record_revisions` | append-only copy on process, reprocess, verify, reopen |
| Exceptions | `hr_attendance_exceptions` | one per employee, date and type |
| Corrections | `hr_attendance_corrections` | request, review, original values |
| Processing history | `hr_attendance_processing_runs` | filters, counts, errors |

## 2. Devices and identifiers
Devices are configuration (code, name, maker, model, serial, location, section, connection type, host, port, time zone, notes). *Last synchronisation* and *connection status* stay empty until a direct integration exists.

Identifiers stay in `hr_employee_device_ids`, now optionally tied to a device, with active flag and validity dates. They are text (leading zeros kept). One active identifier per device per employee; an ended one can be issued to someone else and the old row remains as history. Matching order: mapping for that device → general identifier labelled with the device code → general identifier labelled `default`. Two candidates, or none, means **unmatched**. Employee numbers and codes are never assumed to be device identifiers. The employee form manages only general identifiers; device mappings are managed on the device page.

## 3. CSV import
Header row required; comma, semicolon or tab; UTF-8 (other input is read as Windows-1252); up to 10 MB and 100,000 rows; read in batches of 500.

| Field | Required | Notes |
|---|---|---|
| Employee device ID | yes | kept as text |
| Date and time, or Date + Time | yes | format chosen from a list; parsed strictly |
| Punch type | no | words for IN / OUT / Break OUT / Break IN are editable per import (add numeric codes there; none are assumed). Unrecognised = Unknown, original kept |
| Device code | no | otherwise the device selected for the file |
| External event ID | no | used for duplicate detection when present |

Flow: choose file → map → preview (writes nothing) → confirm → summary. Times are converted from the chosen source time zone to Asia/Colombo; the original text is kept.

**Duplicates:** fingerprint = device + event id, or else device (or "file") + identifier + second + punch type. Re-uploading a file adds nothing. Two events identical in all of these, without an event id, cannot be told apart and count as one. Unreadable rows are stored as *invalid*; unmapped identifiers as *unmatched* with an "Unknown employee" exception. Map the identifier, then **Match unmatched again**.

Importing needs `attendance.checkins.import` **and** no division/department restriction, because a file can contain anyone.

## 4. Manual check-ins
Employee, date and time (not future, within employment), type, reason, notes; marked `manual` with the author. They never replace device events.

## 5. Device adapter interface (future)
`Attendance\Devices\AttendanceDeviceAdapter`: `supports(Device)`, `testConnection(Device)`, `fetchEvents(Device, ?since): iterable<RawPunch>`. A future adapter returns `RawPunch` values to `PunchIngestor`, which does matching and de-duplication for every source. No implementation exists; no model, protocol, SDK, port or authentication is assumed. Credentials, if added, must be encrypted. Never collect fingerprint or face data.

## 6. Processing
`AttendanceProcessingService` reads schedules only through `ScheduleResolver` and computes each day with the pure `AttendanceCalculator`.

* **Association.** A punch inside one shift's recognition window belongs to that shift. Inside two, it is used by neither and both days get *Conflicting shift association* (e.g. a night shift ending 08:00 followed by a day shift starting 08:00: roster a rest day or correct the day). Outside all windows it stays on its calendar date; on a scheduled day it is flagged *Unmatched punch* and not counted.
* **Interpretation** comes from the Working Time Rule: punch method (explicit IN/OUT, or alternating) and hours method (first IN to last OUT, or matched intervals). If either is unset the day is *Pending / needs configuration*. A method left unset in a shift's dated version may be filled from the current rule; a value that was set is never replaced. On unscheduled days fully explicit IN/OUT punches are matched as intervals.
* **Break IN** = returning from a break (acts as IN); **Break OUT** = leaving (acts as OUT).
* **Missing punches are never guessed.** While a shift's window is still open the day is Pending with no missing-punch exception.
* **Absence.** A scheduled day without punches is *Pending* until an authorised user sets *Source data complete through* (Settings) to that date or later; then it is *Absent*.
* **Classification with complete punches:** off day → Holiday Worked or Unscheduled Work; no shift → Unscheduled Work; rostered holiday work → Holiday Worked; otherwise the thresholds (absent below, full day, half day). With no thresholds configured the day is Present **and flagged for review**; time between thresholds that none covers stays Pending.
* **Future** dates and shifts whose window has not opened are skipped.
* **Idempotent:** unchanged results create no revision. Verified records are skipped.
* Range limit 62 days per run. **Preview** computes without writing.

### Time figures
| Figure | Meaning |
|---|---|
| Raw elapsed | first to last punch |
| Measured worked | by the hours method |
| Recorded breaks | gaps between matched intervals |
| Scheduled paid / unpaid | from the shift |
| Adjusted | worked, plus punched-out paid break time (up to the scheduled paid total), minus unrecorded unpaid breaks only if the rule has **Deduct unrecorded unpaid breaks** (off by default). Gaps already excluded are never subtracted again |

Late/early: actual minutes after start / before end are stored; a flag is raised only **beyond** the grace period. No minutes are made deductible. Night shifts have no breaks configured, so none are applied.

### Overtime preparation
Only when the rule's identify flags are on, and only as candidate minutes: holiday minutes (by the calendar date actually worked, so a shift crossing into a holiday counts just the part after midnight), else before start / after end, else other. A minute is counted once. Worked intervals are stored as midnight-split segments. Nothing is approved or priced.

### Snapshots
Each record stores home division/department/location (rebuilt from transfers), the actual working division from a temporary assignment covering the whole shift (otherwise flagged undetermined), shift, times, calendar, holiday, rules and the punches used. Editing configuration does not change stored records; only explicit reprocessing does, and that keeps the previous revision.

## 7. Exceptions
Statuses Open, Under Review, Resolved, Dismissed (resolve and dismiss need a note). Reviewing changes no figures. Reprocessing resolves those no longer detected and keeps human decisions unless the underlying facts changed.

## 8. Corrections
Draft → Submitted → Approved | Rejected; Draft/Submitted → Cancelled. Types: IN/OUT times, or classification (Present, Absent, Half Day). Approval applies the values **on top of** raw punches during processing (so it survives reprocessing) and creates a new revision. Self-approval (own request, or own attendance) is refused unless enabled in Settings, including for Super Administrators. A verified day must be reopened first.

## 9. Verification and locking
Verify one or many. Pending records and records with unresolved critical exceptions need `attendance.verification.override` and a reason. Verified records are locked against reprocessing and corrections until reopened with a reason. **Payroll must consume verified records only.**

## 10. Dashboard and reports
Scoped figures per date; metrics overlap and an IN without an OUT does not mean someone is on site. Reports: daily, monthly summary, matrix (31 days), late, early, missing punches, holiday work, exceptions; CSV export needs its own permission and neutralises spreadsheet formulas. No money appears anywhere.

## 11. Before first use
1. Set punch and hours methods (and, when decided, thresholds and overtime flags) on each Working Time Rule **before** assigning shifts for the dates you will import.
2. Create devices and map identifiers.
3. Assign shifts (and roster rest days after night shifts).
4. Grant `attendance.*` permissions.
5. Import, process, review, then confirm data completeness.

## 12. Limitations
* No direct device connection, scheduled processing or leave integration.
* Department/division calendars resolve from the employee's current assignment until a day is processed (see SCHEDULING.md §7).
* Unpaid break deduction uses the scheduled duration, not break times.
* Punched-out time of any reason is credited up to the paid break total.
* A punch on an unscheduled night that crosses midnight is split between the two calendar dates.
* Processing, preview and import run inside the web request.
