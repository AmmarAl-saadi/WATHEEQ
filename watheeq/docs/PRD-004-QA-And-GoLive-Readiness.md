# Watheeq ERP — Real-World QA Audit & Go-Live Readiness PRD (v9.4)

| Field | Value |
| --- | --- |
| Document | PRD-004 — Real-World Accounting QA & Go-Live Readiness |
| Version | 2.0 (Updated post-v9.3 QA & v9.4 G1–G3 fixes) |
| Date | 10 December 2026 |
| Reference Specification | *Jordan ERP Master Software Requirements & Development Specification* v2.0 (26 Nov 2026) |
| Conformance Score | **90.00 / 100** (`28/28` code requirements verified, `13/13` handover docs, `0/10` human gates signed) |
| Automated Suite | **250+ tests passing**, including `RealWorldTradeCycleTest` (10 tests, 122 assertions) and `GoLiveBlockersG1G2G3Test` |
| Bilingual Integrity | **4,111 translated phrases, 0 missing** (`php artisan ui:extract`) |

---

## 1. Executive Verdict for a Real Accounting Manager

**Is the core accounting engine real or a demo?**
**The engine is 100% real.** On a clean company (`RealWorldTradeCycleTest`), it passes every real-world accountant scenario:
- Credit purchase (100 × 8.000) → Credit sale (40 × 25.000) → Cash collection → Supplier payment → Exact 3-decimal fils balance sheet (`10,840.000 = 160.000 + 10,680.000`), VAT due `32.000`, profit `680.000`.
- Credit limit enforcement (refuses sale exceeding limit with zero partial writes).
- Negative stock protection (refuses overselling and rolls back).
- Immutable posted journals & linked reversals (refuses double-reversal).
- Tax-inclusive rounding to the fils (`2 × 17.250 − 4.500 = 30.000` → Net `25.862` + VAT `4.138`).
- Closed fiscal period lock & reopen.
- Jordanian Payroll (SSC employee/employer split + tax bands + duplicate-run refusal).
- Year-end close posting a balanced closing entry to Retained Earnings (`302`) *(fixed in v9.4)*.
- Customer credit notes for partial returns without voiding the original invoice *(added in v9.4)*.

**What still makes the live instance look like a "demo" to a buyer?**
The **code** is production-grade, but the **shipped demo database (`database.sqlite`) and frontend asset loading** still have visible "demo" defects that an experienced accounting manager will spot immediately.

---

## 2. Live Audit Findings (Measured on 2026-12-10)

### 2.1 Database & Accounting Data Defects (Live `database.sqlite`)

| # | Severity | Finding | Measured Evidence | Action Required |
| --- | --- | --- | --- | --- |
| **D1** | **Blocker** | **Stored account balances drift from posted ledger** | Posted ledger debits = credits = `14,717.200 JOD`, but `SUM(accounts.balance)` = `494,494.080 JOD` across **15 drifting accounts**. | Run `php artisan accounting:rebuild-balances` (shipped in v9.4) and re-seed demo data exclusively through `PostingService`. |
| **D2** | **High** | **Duplicate demo master records** | `شركة المقاولات الحديثة ذ.م.م` appears **2×** in `contacts`; `شاشة عرض ذكية 65 بوصة` appears **2×** in `products`. | Deduplicate demo seeders so dropdowns never show duplicate names. |
| **D3** | **High** | **Out-of-scope hotel data leaks into accounting** | `1` voucher in `vouchers` belongs to a hotel guest (`نزيل`). | Remove/hide hotel module & seed rows from trading/service company demos. |
| **D4** | **High** | **Go-live statutory tables are empty** | `tax_codes: 0`, `tax_rules: 0`, `payroll_rules: 0`, `fiscal_periods: 0`, `roles: 0`. | Populate approved Jordanian VAT codes, SSC/income-tax payroll rules, and 12 open fiscal periods before customer handover. |

### 2.2 UI / UX & Hosting Defects

| # | Severity | Finding | Evidence | Action Required |
| --- | --- | --- | --- | --- |
| **U1** | **Blocker (Private/Gov Hosting)** | **External CDN dependencies + dual CSS frameworks** | `app.blade.php` loads runtime `/js/tailwind.js` AND `bootstrap@5.3.3` RTL (`cdn.jsdelivr.net`), `bootstrap-icons` (`cdn.jsdelivr.net`), and `Google Fonts` (`fonts.googleapis.com`). Offline/intranet servers will render broken UI. | Compile Tailwind CSS locally (`public/css/app.css`) and self-host icons/fonts; remove CDN links. |
| **U2** | **Fixed in v9.1** | **Cluttered 31-link flat header bar** | Replaced with **8 grouped dropdown menus** (Arabic RTL & English LTR, 0 missing translations). | Verified in `app.blade.php` and `lang/en/ui/phase4.php`. |
| **U3** | **Medium** | **Responsive top-bar crowding below 1024px** | Company name, tax number, and user chip wrap/collide on narrow viewports (`<1024px`). | Collapse secondary metadata (tax number, date) into a mobile menu below `lg`. |
| **U4** | **Medium** | **Direct balance entry on `storeAccount`** | Account creation form writes `accounts.balance` directly without a journal entry, causing immediate ledger drift. | Remove direct balance editing from `storeAccount`; require Opening Balance Journal Entry. |
| **U5** | **Medium** | **Voucher contact lookup by name** | `PostingService::createVoucher()` matches contacts by `contact_name` string instead of `contact_id`. | Switch voucher form and service to require validated `contact_id`. |

---

## 3. Alignment Against Reference Specification (v2.0, Sections 01–20)

| Spec Area | Status | Notes |
| --- | --- | --- |
| **01–02** Scope, Localization, Core Accounting | **Complete (Code)** | 3-decimal JOD (`fils`), AR/EN RTL/LTR, immutable ledger, recurring, accruals/amortisation, budgets, write-offs, consolidation, year-end closing entry (v9.4). |
| **03–04** Jordan Tax Engine & JoFotara | **Built / Needs Live Creds** | Effective-dated rules, snapshots, classification/exemption reasons, recoverable input tax, JoFotara outbox adapter. Needs live ISTD credentials & accountant sign-off. |
| **05–11** Commercial & Operational Modules | **Complete (Code)** | CRM pipeline, quotation versions, reservations/ATP, debit/credit notes, 3-way match, landed cost, FIFO/weighted-avg inventory, cheques/collections, payroll/attendance, projects/BOQ/progress billing, POS offline policy, fixed assets, manufacturing, e-commerce, universal data import (v9.2). |
| **12–13** Architecture & Data Model | **Documented Deviation** | Laravel 13 / PHP 8.3 / MySQL-SQLite instead of Django/Next.js/PostgreSQL. Hybrid `id` + indexed `uuid` added in v9.1. |
| **14–16** API, Security, UX, AI | **Complete (Code)** | REST API v1 with token auth, RBAC (`RoutePermissionAuditTest`), hash-chained audit log, read-only AI guard, 8-dropdown bilingual UI. |
| **17–20** Testing, Handover & Human Gates | **90/100 (10 Gates Open)** | 250+ automated tests, 13/13 handover docs verified. 10 sign-off packs in `docs/signoffs/` await human signatures (Accountant, Tax Advisor, ISTD, Security, Ops). |

---

## 4. Prioritized Action Plan to Reach "100% Sellable"

1. **Immediate (Before Any Customer Demo):**
   - Run `php artisan accounting:rebuild-balances` on the demo database and clean the 3 demo anomalies (duplicate contact, duplicate product, hotel guest voucher).
   - Remove direct `accounts.balance` editing from `storeAccount` (enforce opening balance journal entries).
2. **Pre-Production Hardening:**
   - Self-host CSS/icons/fonts (eliminate `cdn.jsdelivr.net` and `fonts.googleapis.com` for private/government deployments).
   - Update `createVoucher()` to require `contact_id` instead of matching by name.
   - Fix narrow-viewport (`<1024px`) top-bar wrapping.
3. **Human & External Certification Gates (Final 10 Points):**
   - Populate `tax_codes`, `tax_rules`, `payroll_rules`, and `fiscal_periods` with accountant-approved Jordanian figures.
   - Execute live ISTD/JoFotara sandbox test (accept, reject, timeout reconciliation).
   - Run MySQL backup/restore drill and independent security review, then sign all 10 packs in `docs/signoffs/`.

---

## 5. Live Chrome Production QA Audit (`https://watheeq.dctechjo.com/` — 2026-12-10)

A live Chrome walkthrough audited **22 production pages** as Super Admin in both Arabic (RTL) and English (LTR):

- **Stability:** **22/22 pages HTTP 200**, **0 JS runtime errors**, **0 404/500 network errors**, self-hosted `/vendor/bootstrap/*` loaded cleanly, and **0 Arabic UI strings leaked** in the 8-dropdown English header.
- **P0 Blockers Discovered Live (Must Fix Before Selling):**
  1. **Cross-module ledger discrepancy & negative demo balances:** `/reports` shows `-1,104.000 JOD` stored-balance drift banner, Total Assets `-2,974.960`, Bank `-5,500.000`, Inventory `-626.000`; Receivables differs across Dashboard (`35,935.040`), `/insights` (`5,882.000`), and Balance Sheet (`1,078.800`).
  2. **Broken A4 Invoice Print View (`/invoices`):** Renders a hardcoded dummy line (`"Commercial line per the supply order"`), 2-decimal JOD (`660.00`), and prints *"Certified e-invoicing stamp — compliant with the Jordanian tax authority"* on an unsubmitted invoice.
  3. **Sales Invoice Editor LTR bugs (`/invoices/create-editor`):** Hardcoded RTL in English mode, clipped/overlapping inputs, `0.00` 2-decimal price default, `صندوق` mistranslated as `Cash box`, stray `103` placeholder, and suppliers listed in Customer dropdown.
  4. **Internal QA/Spec UI exposed in production:** `/platform` shows `0/13 Missing`, `0/10 Unsigned`, `§8`/`§9`; reports leak `§02-05` breadcrumbs.
  5. **`/tax-classification` overwrite bug:** Every row's `<select>` defaults to `Standard` instead of the current classification (`EXEMPT`/`VAT0`), silently resetting on Save.
- **P1 High-Priority Defects:**
  - `instantpage.js` prefetches `GET /language/en` on hover (mutates session language — needs `data-no-instant` on `/language/*` and `/logout`).
  - `/hr` headcount mismatch (`10` vs `11`), 6 duplicate test employees (`9901002233`), and self-looping hub links.
  - Unlabeled CoA dropdowns on `/amortisation` and `/commercial`; duplicate brand text `Watheeq | Watheeq` in English mode; `bootstrap.rtl.min.css` loaded in LTR mode.

## v9.9 – v10.0 Final Go-Live, RBAC Workspaces & Hesabate Parity Sign-Off (2026-12-12)
- **Accounting Engine Sign-Convention Fix (`v9.10`):** Aligned `RebuildBalancesCommand` and `ReportsController` to `JournalService`'s natural-sign convention — verified `cacheDrift === 0.000` across full multi-module E2E transaction cycles.
- **3-Decimal JOD & Bilingual Polish (`v9.9` – `v9.11`):** Dynamic LTR/RTL on all 56+ views, `step="0.001"` on all 26 money forms, `.toFixed(3)` everywhere, real searchable `🔍` Product Catalog Selector Modal on `/invoices/create-editor`, zero legacy Hesabate branding, 4,214/4,214 translated phrases (0 missing).
- **Department-Separated RBAC Workspaces (`v9.12` – `v9.13`):** Populated `role_permissions` and `user_roles` for all 9 commercial roles (`admin`, `accountant`, `finance_manager`, `hr`, `cashier`, `sales`, `warehouse`, `hotel`, `auditor`), gated top nav, Quick Tools, and Dashboard per department with HTTP 403 backend enforcement and 1-click Super Admin Role Preview + Return banner.
- **47-Sub-Page Hesabate Deep Benchmark & Priority-A Workflows (`v10.0`):** Inspected all 47 sub-pages across Hesabate's 4 circled hubs (`تعريفات`, `الفواتير والسندات`, `حساباتي HR`, `حساباتي POS`) and implemented:
  1. 1-click **View Posted Accounting Entry (`عرض القيد`)** modal on every invoice and voucher row (`GET /accounting/source-entry/{type}/{id}`).
  2. Real `|<<` `<<` `استعلام` `>>` `>>|` record navigation + **`جديد مشابه` (Clone)** on Invoice & Voucher editors (`GET /invoices/lookup`, `GET /vouchers/lookup`).
  3. Inline **`+` Quick-Add Customer/Supplier** modal (`POST /contacts/quick-store`) + 1-click Customer Statement (`📄`) button on Invoice & Voucher headers.
  4. **1-Click Export Excel (UTF-8 BOM CSV)** on Trial Balance, Income Statement, and Balance Sheet (`GET /reports/export-csv`).
  5. **Cashbox-to-Cashbox / Treasury Transfer (`سند من صندوق إلى صندوق`)** posting balanced GL entries (`POST /treasury/transfer`) + direct **Expense Voucher (`سند صرف مصروف`)** shortcut.
- **v10.1 Live Print Options Engine & Profit/Backup Tools:** Fixed `print_options.blade.php` textareas and wired `PrintTemplateService` live into `invoice_print.blade.php` (accent color, custom header/notes with merge tags, column visibility matrix, AR/EN Tafqeet, customer balance, signatures, JoFotara QR), plus `/reports/sales-profit` and 1-click DB backup download (`/admin/backup-download`).
- **v11.0 All-in-One Enterprise Workplace Suite:** Added Restaurant/Café Floor & Table Map (`/pos/tables`) + POS Hold/Recall (`F9`) & F-key shortcuts (`F2`/`F5`/`F9`), Pharmacy/Food Batch & Expiry Alerts (`/reports/expiry`), Physical Stocktaking Reconciliation with balanced GL adjustment (`/inventory/stocktake`), 1-click Hotel Housekeeping Room Statuses (`/hotels/rooms/{id}/status`), Cost Centers P&L Report (`/reports/cost-centers`), Top-Bar Live Operational Notifications Bell (`🔔`), and 1-Click Industry Workplace Profile selector (`/admin/industry-profile`).
