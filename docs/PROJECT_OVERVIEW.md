# Project Overview

**Tex** is the ERP for **Bluetex Private Limited (BPL)**, a single legal company running two independent manufacturing business divisions — **Socks** and **Garment** — with a shared **Operations** classification for common costs (utilities, site services, shared administration).

## Goals
- One system for organisation, HR, attendance, leave, payroll, inventory, purchasing, selling, manufacturing, subcontracting, quality, accounting, assets, maintenance and reporting.
- Separate financial and operational reporting per division.
- Simple, compact, fast UI (functional simplicity in the spirit of ERPNext, original design).
- Backend suitable for a future separate frontend / mobile app via REST APIs.

## Out of scope (initially)
ERPNext API integration (data comes in via Excel/CSV/JSON import), multi-company.

## Defaults
| Item | Value |
|---|---|
| Company / abbreviation | Bluetex Private Limited / BPL |
| Time zone / locale | Asia/Colombo / en |
| Currency | LKR |
| Financial year | 1 April – 31 March |
| Database | MySQL, InnoDB, utf8mb4 |

All of the above become editable settings (Phase 01.05+); see DECISIONS D-007.
