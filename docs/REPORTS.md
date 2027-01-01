# Reports (Phase 01.09B)

Sidebar module **Reports**; module `app/Modules/Reporting`. No report tables.

A business module registers a `Report` (key, name, category, group, owning module, view permissions, export permission, query closure, filters) with `ReportRegistry`. The Reporting module provides discovery, filters, pagination, totals and CSV export (formula-safe). Queries stay in the owning module and apply the viewer's permissions and division/department scope; the Reports module grants no access of its own. Export is audited.

Human Resources: employee register, headcount, confirmation due, shift assignments, roster; attendance (daily, monthly, matrix, late, early, missing punches, holiday work, exceptions); leave balance and history; monthly and approved overtime; payroll register, summary by division, deductions, contributions.

Limitations: CSV only (no Excel), no scheduled or custom reports.
