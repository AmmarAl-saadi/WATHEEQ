# Watheeq ERP — PRD: Path to 100% Specification Conformance

**Document** PRD-002 · **Version** 1.1 · **Date** 1 December 2026
**Product** Watheeq — 67 tables, 149 routes, ~6,500 lines in `app/`
**Reference** Jordan ERP Master Software Requirements & Development Specification **v2.0** (26 Nov 2026) + Visual Guide **v3.0**
**Status** Draft for approval
**Platform** Fixed by contract and out of scope for this document. See §0.

---

## 0. Platform constraints

The delivery platform is a contractual constant. This PRD does not re-open it, does not propose replacing it, and does not schedule work to migrate away from it. Every ticket in §5 is designed to run on it as it is.

Those constraints are engineering requirements, not preferences. They are numbered so tickets can cite them.

| ID | Constraint | Consequence for design |
|---|---|---|
| **P-1** | One server-side application, deployed by file transfer to a shared hosting account | No containers, no orchestration, no custom system services, no root. Deployment is a file sync plus a forward-only migration run. |
| **P-2** | No long-running background daemons or supervisor processes | Queue work runs from scheduled invocations. Every job must be **resumable and idempotent**, because it can be interrupted mid-run with no graceful shutdown. Latency is bounded by the scheduler interval, not by a worker loop. |
| **P-3** | One server-side relational database, with fixed-precision decimal storage | Money is `DECIMAL(24,8)` end to end. No floating point in any ledger path, ever. |
| **P-4** | No guaranteed in-memory cache service | Cache is an optimisation only. Correctness may never depend on a cache being present or warm. |
| **P-5** | No database superuser rights and no server-side extensions | Row-level security is replaced by: tenant-scoped query builders, composite foreign keys, database constraints, and an isolation test suite that proves the scoping (§5, S-08). |
| **P-6** | Bounded disk and per-account resource limits | Attachments need quotas, retention and archive rules (§11-05); exports and backups stream rather than buffer. |

**Two spec clauses therefore need a documented adaptation rather than the textbook product.** They are not waived: the requirement is met by a different mechanism, and the mechanism is what gets tested. Both are recorded in Appendix A, and both are cited as deviations in the platform decision record (§3, D-01).

---

## 1. Purpose

This PRD defines the engineering work required to move Watheeq from its audited **≈43 / 100** to **100 / 100** against the reference specification, and defines precisely what "100%" is allowed to mean so that the number cannot be gamed or misread.

It is a gap-closure plan, not a redesign. The financial core that already exists — the journal, posting, cheque and payroll services, the money value object, the period guard — is sound and is treated as an asset to keep, not a liability to replace. The largest gaps are **evidence** (no tests at all until Sprint 0), **governance** (no approval workflow, stub permissions), and **statutory configurability** (one tax rate per tenant, no effective-dated rules).

### 1.1 Problem statement

The product demonstrates correct accounting on the happy path but cannot survive an audit, a second tenant, or a tax-rate change:

- There is no feature test suite. Sprint 0 created a unit harness and two golden cases; every other financial guarantee still rests on manual inspection.
- Every document posts immediately on creation. The spec's lifecycle (`02-02`: draft → submitted → approved → posted → reversed) does not exist, so maker-checker (`14-03`) and approval thresholds cannot be enforced.
- The user-switch route lets an authenticated user impersonate another user, and the tenant resolver silently fell back to the first tenant row. Sprint 0 closed both; the permission matrix behind them is still a stub.
- Tax is a single rate stored on the tenant row. `03-01`…`03-05` require effective-dated rule versions, zero-rated vs exempt vs out-of-scope, mixed rates, and a preserved rule snapshot per issued document.
- An e-invoicing outbox table exists but no worker reads it, so `04-04`'s transactional outbox and retry-with-reconciliation behaviour is unimplemented.

### 1.2 Goals

| # | Goal | Measure |
|---|---|---|
| G1 | Every P0 requirement has automated evidence | ≥ 1 test per verified sub-requirement; the suite is green in CI |
| G2 | No cross-tenant or privilege-escalation path | isolation + permission tests pass; §15 acceptance met |
| G3 | Statutory values are configurable and versioned, never hard-coded | tax and payroll rates change with zero deploys |
| G4 | The ledger is the single authority | every module's trial balance reconciles after each scenario |
| G5 | Traceability from spec clause to code to test | one row per sub-requirement, 100 rows total |

### 1.3 Non-goals

- No rewrite of the accounting engine's mathematics; integer-fils arithmetic is retained and only widened (§5).
- No new commercial features beyond what the spec lists.
- No mobile client unless §12/§05 mobile scope is confirmed by D-03.
- No AI features before §16-04 controls exist (no unrestricted SQL, no autonomous posting).

---

## 2. What "100%" means

### 2.1 Scoring rule

The score is mechanical, so it can be recomputed by anyone:

- **20 sections × 5 points = 100 points.**
- Each section's 5 points are divided **equally among its numbered sub-requirements**. §02 has `02-01`…`02-06`, so each is worth 0.83. §01 has four, so each is worth 1.25.
- A sub-requirement earns:
  - **0%** — missing.
  - **50%** — implemented and manually demonstrable, but no automated evidence.
  - **100%** — **Verified**: code + passing automated test + an evidence artifact (test output, or a signed accountant/QA record for §17 and §20 items).

No sub-requirement can reach 100% without a test. This is intentional. `17-05` makes test evidence a release gate, so a feature with no evidence is worth half credit by definition. **100% therefore means 100% implemented *and verified*, which is the only version of the number that survives an audit.**

### 2.2 Baseline and target

| § | Section | Pts | Baseline | Gap | Pts | Section | Baseline | Gap |
|---|---|---|---|---|---|---|---|---|
| 01 | Scope & governance | 5 | 2.8 | 2.2 | 11 | Additional modules | 5 | 1.5 | 3.5 |
| 02 | Financial accounting | 5 | 2.3 | 2.7 | 12 | Architecture & tech | 5 | 1.8 | 3.2 |
| 03 | Jordan tax engine | 5 | 1.8 | 3.2 | 13 | Database & data model | 5 | 2.3 | 2.7 |
| 04 | E-invoicing | 5 | 2.0 | 3.0 | 14 | API & workflow | 5 | 1.3 | 3.7 |
| 05 | Sales & CRM | 5 | 2.5 | 2.5 | 15 | Security & privacy | 5 | 1.3 | 3.7 |
| 06 | Purchasing & imports | 5 | 2.8 | 2.2 | 16 | Reporting, UX & AI | 5 | 1.3 | 3.7 |
| 07 | Inventory & warehouse | 5 | 2.5 | 2.5 | 17 | Testing & release gates | 5 | 0.4 | 4.6 |
| 08 | Banking & cheques | 5 | 3.0 | 2.0 | 18 | Roadmap & staffing | 5 | 1.5 | 3.5 |
| 09 | HR & payroll | 5 | 2.5 | 2.5 | 19 | Commercial, migration, handover | 5 | 0.8 | 4.2 |
| 10 | Projects & field service | 5 | 1.3 | 3.7 | 20 | References & open decisions | 5 | 0.8 | 4.2 |

**Total ≈ 43.0 / 100.** The baseline column is an estimate from code inspection; the traceability matrix (Sprint 0, item 8) replaces it with a clause-by-clause register that anyone can audit, expected to land within ±5 points of these figures.

### 2.3 Sections that cannot reach 100% from code alone

Five items are satisfied by **documents and signatures**, not commits. They stay in the matrix with an owner and a date, and are listed here so nobody discovers them at the end:

| Item | Spec | Owner | Deliverable |
|---|---|---|---|
| Dated legal requirements matrix | 20-04, 03-05 | Jordanian accountant + compliance owner | Signed register of official source, effective date, affected taxpayers |
| Accountant sign-off on posting and tax results | 17-05 | Jordanian accountant | Signed golden-case sheet |
| Independent security review / penetration test | 15 acceptance | External | Report + zero open critical/high findings |
| Live government integration evidence | 04 acceptance | Integration owner | Accepted, rejected, timeout, duplicate and return transcripts |
| Pilot parallel-run reconciliation | 17-05, G3 | Product owner | Legacy vs Watheeq control totals reconciled |

**Engineering's job is to make each of these possible.** A feature that can be signed off in ten minutes is worth more than one that takes a week of manual evidence gathering.

---

## 3. Decisions required before Phase 1

Four decisions gate the schedule. None of them is a coding task, and all of them cost more if deferred.

### D-01 — Platform ratification (blocks §12, worth 5 points)

§12-01 names a specific framework pair, a specific broker technology and a specific mobile toolkit. The delivery platform is fixed by contract (§0), so no amount of feature work can close this by compliance: it is a ratification question, not an engineering one.

| Option | What it means | Cost | When to choose it |
|---|---|---|---|
| **A. Adopt the spec's named stack** | Re-express ~6,500 lines of working business logic on the named frameworks and brokers, then continue. | 9–14 months to reach today's parity, then continue | §12 is a contractual obligation that overrides the platform contract, or the team already writes those frameworks daily |
| **B. Ratify the current platform by amendment** | A decision record states that the platform is fixed, that §12's *intent* is honoured, and that two clauses (§12-04 broker, §13-05 row-level security) are met by different mechanisms. | 3 weeks of platform work (WS-13) | Platform is fixed (the case here) — **recommended** |
| **C. Do nothing** | §12 stays at 1.8/5 permanently and the deviation remains undocumented. | 0 | Never — an undocumented deviation is the worst outcome |

**Recommendation: B.** §12's substance is architectural, not tribal: *modular monolith, explicit service interfaces, no direct cross-module ledger writes, transactional outbox, idempotency keys, structured logs, correlation IDs, health checks, no external API calls inside long transactions.* The current platform satisfies all of it; the accounting services already implement the interface discipline. The framework names in `12-01` are a preference, and preferences can be amended by signature.

**Whichever option is chosen, one migration is non-negotiable:** the embedded single-file store must be replaced by the fixed server-side relational engine. Four clauses make this mandatory:

- `02-06` requires `DECIMAL(24,8)` intermediate precision; the embedded engine has no fixed-decimal type.
- `13-05` requires row-level security and optimistic concurrency for drafts; the embedded engine has neither, and serialises all writers.
- `07-05` requires atomic stock updates under concurrency, which cannot be demonstrated on a writer-serialising engine.
- `17-04` requires load evidence (p95 < 2 s); a single-writer store cannot produce it.

### D-02 — Statutory baseline (blocks §03 and §09, worth 10 points)

`03-05` and `20-04` require a dated legal matrix signed by a Jordanian tax specialist before statutory rules are coded. Deliverable: a register listing, per rule, the official source, effective date, affected taxpayer categories, and a regression case. Owner: accountant + compliance owner. Effort: ~5 accountant-days, zero developer-days.

Until it exists, rates stay configurable and unset. The payroll service already behaves correctly here — it refuses to run until contribution and income-tax rates are configured rather than inventing them. That behaviour is the standard for the whole tax engine.

### D-03 — Scope ratchet (blocks §11)

Confirm P2 (manufacturing, e-commerce, advanced analytics) is inside the 100% target, or defer it in a **signed deviation register**. Deferring is legitimate; an undocumented deferral silently costs points and is the reason 43% can look like 60% from the inside.

### D-04 — Money and data policy (blocks §02-06, §07-05, §13-05)

Adopt: storage `DECIMAL(24,8)`, posting precision 3 decimals (fils) for JOD, the money value object retained with scale driven by currency rather than a hard-coded constant. Document the rounding policy per currency in the accounting manual (`19-04`).

---

## 4. Target architecture

| Concern | Today | Target | Spec |
|---|---|---|---|
| Database | Embedded single-file store, no fixed-decimal type | Server-side relational engine, UUID primary keys, tenant-aware composite foreign keys, `DECIMAL(24,8)` money | 12-01, 13-05 |
| Queue | Unused jobs table; outbox table never read | Scheduled outbox relay (P-2), resumable and idempotent, exponential backoff | 04-04, 12-04 |
| Accounting boundary | Service layer already owns posting | Same, plus a guard forbidding ledger writes outside the journal service | 12-02 |
| Document states | None — posts on create | Explicit state machine + approval log | 02-02, 14-03 |
| Authorization | Module name-prefix matching | Permission matrix scoped tenant/company/branch/action | 15-01 |
| Tenant context | Session → user → **first tenant** fallback (closed in Sprint 0) | Session → user → hard 403 | 13-05, 15-01 |
| Numbers | Fixed 3-decimal constant | Currency-driven scale, `DECIMAL(24,8)` storage | 02-06 |
| CI | Syntax lint only | Lint + migration check + full suite + isolation suite | 12-03, 17-05 |
| Observability | None | Structured logs, correlation IDs, `/health`, queue-depth and posting-failure counters | 12-04 |
| Background work | None | Scheduled tasks only; every job re-entrant after interruption | P-2 |

---

## 5. Workstreams and tickets

Estimates are developer-days for a mid-level developer already familiar with the codebase. **Tests are written inside each workstream**, not deferred to WS-17: a ticket is not done until its test is in CI.

### WS-1 · Security and tenancy (§15, §13-05) — 18 d · **finish first**

Sprint 0 closed S-01, S-03 and S-04. The remainder is what makes the rest of the plan trustworthy.

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **S-01** | ✅ User-switch routes require an administrative actor, CSRF and an audit row per switch. | 15-01, 15-03 | 1 |
| **S-02** | Replace module **name-prefix matching** with a real permission matrix: roles, permissions, role-permission and user-role tables; `can('module.action')` route middleware; scope by tenant, company, branch and action. The permissions screen is currently a redirect stub. | 15-01 | 6 |
| **S-03** | ✅ Tenant fallback deleted; missing tenant context is a 403 plus audit entry. | 13-05, 15-01 | 0.5 |
| **S-04** | ✅ OTP no longer logged in plaintext; store a hash, 5-minute expiry, max 5 attempts, single use. | 15-02, 15-03 | 1 |
| **S-05** | Encrypt e-invoicing taxpayer credentials and secrets at rest; redact from logs, exports and error pages; rotation runbook. | 04-01, 15-02 | 1.5 |
| **S-06** | Make the audit log append-only — no update/delete code path, revoked privileges, protected from ordinary administrators. Log login, data change, approval, posting, export and privileged actions. | 15-03 | 3 |
| **S-07** | Session security: absolute and idle expiry, regeneration on privilege change, rate limits on every auth and API route, verify password hashing configuration. | 15-02 | 2 |
| **S-08** | Cross-tenant isolation suite: two tenants, every list/detail/report/API route, assert 403 or empty — never another tenant's row. This is the executable form of P-5. | 15 acceptance, 17-04 | 3 |

### WS-2 · Document lifecycle and approvals (§02-02, §14-03) — 14 d

The single largest structural gap: documents post on creation, so there is nowhere to put a control.

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **L-01** | `status` + transition map on invoices, vouchers, journal entries and expenses: `draft → submitted → approved → posted → reversed`, one allowed-transition table, an illegal-transition exception. | 02-02 | 4 |
| **L-02** | `approval_logs` table; approval thresholds by amount, discount %, credit overrun and stock variance; maker ≠ checker enforced. | 14-03 | 4 |
| **L-03** | Store a hash of material fields on approval; any material edit invalidates the approval and returns the document to `draft`. | 14-03 | 1 |
| **L-04** | Explicit actions `submit`, `approve`, `post`, `reverse`, `cancel` — no state reached by a side effect of an update. | 14-02 | 3 |
| **L-05** | Enforce posted immutability at the database level (constraint or guarded model) plus a test that an update attempt fails. | 02-02, 13-05 | 2 |

### WS-3 · Accounting core (§02) — 30 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **A-01** | `fiscal_periods` table + close/reopen workflow with reason and audit; the period guard reads periods, not just fiscal years. | 02-04 | 4 |
| **A-02** | Year-end closing: retained earnings, opening balances, controlled reopening, comparative periods. | 02-04 | 5 |
| **A-03** | Recurring entries, accruals, prepayments and adjusting entries as scheduled templates (P-2 safe). | 02-04 | 4 |
| **A-04** | Subledger depth: allocations against specific invoices, partial payments, advances, write-offs with approval, installments. | 02-03 | 5 |
| **A-05** | Aging buckets (current / 30 / 60 / 90 / 90+), credit limits with hard and soft blocks, payment-term enforcement. | 02-03, 05-03 | 3 |
| **A-06** | Reports: general ledger, subsidiary ledger, trial balance, income statement, statement of financial position, cash flow, budgets, cost centres, project profitability, comparisons — each with PDF and spreadsheet export and drill-down to source. | 02-05 | 6 |
| **A-07** | Consolidation with intercompany eliminations. | 02-04 | 2 |
| **A-08** | Money: migrate storage to `DECIMAL(24,8)`, scale per currency, document the rounding policy; keep integer-fils arithmetic inside the money value object. | 02-06 | 3 |
| **A-09** | Reconciliation assertions in tests: AR subledger = GL control; inventory value = GL inventory; every scenario reconciles. | 02 acceptance, 07 acceptance | 2 |

### WS-4 · Jordan tax engine (§03) — 18 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **T-01** | `tax_codes`, `tax_rates`, `tax_rules` with effective dates, taxpayer status, item classification, jurisdiction, legal reference and approval status — replacing the single rate on the tenant row. | 03-01 | 5 |
| **T-02** | Zero-rated vs exempt vs out-of-scope as distinct categories with distinct posting and reporting behaviour. | 03-01 | 2 |
| **T-03** | Mixed rates per document line, special sales tax, line and document discounts, returns, credit and debit adjustments, foreign currency. | 03-02 | 4 |
| **T-04** | Persist the exact rule version used on every issued document (`tax_transactions` + rule snapshot) so a historical invoice can be re-explained after a rate change. | 03-02, 03-05 | 3 |
| **T-05** | Input tax: recoverable vs non-recoverable, import and customs evidence, allocation of non-recoverable amounts to expense or asset cost. | 03-03 | 2 |
| **T-06** | Tax registers, draft returns, withholding, deductible/non-deductible expense reports, configurable filing periods and audit export. | 03-04, 03-05 | 2 |

### WS-5 · E-invoicing (§04) — 20 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **J-01** | Outbox worker over the existing, currently unused outbox table: relay job + scheduled runner (P-2), statuses `pending → sending → accepted / rejected / uncertain / retry scheduled`. Never mark rejected as accepted. | 04-03, 04-04 | 5 |
| **J-02** | Retry with exponential backoff for transient failures; validation failures routed to an operator queue; ambiguous timeout reconciled before any resend. Resumable after interruption. | 04-04 | 4 |
| **J-03** | Archive payload, hash, response, timestamps, attempt count and official identifiers/QR for every submission. | 04-03, 04-05 | 3 |
| **J-04** | Duplicate prevention: unique submission key per invoice version; test that a replayed request cannot create a second submission. | 04-04 | 2 |
| **J-05** | Reconciliation dashboard: local issued vs submitted, alerts for unsent and rejected, return documents under approved rules. | 04-05 | 4 |
| **J-06** | Schema validation against the current official schema before submission; credential rotation runbook. | 04-01, 04-02 | 2 |

### WS-6 · Sales and CRM (§05) — 22 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **V-01** | `quotations` and `sales_orders` tables with versioning, approval and validity, plus quote → order → delivery → invoice → payment → return chain. | 05-02 | 7 |
| **V-02** | Reservation and partial delivery against stock, with release on cancellation. | 05-02, 07-02 | 4 |
| **V-03** | Commercial controls: credit-limit and overdue checks at order and invoice, minimum-margin approval, discount thresholds, salesperson vs accounting permissions. | 05-03 | 4 |
| **V-04** | CRM depth: pipeline stages, activities, follow-ups, forecasts, segmentation, consent-aware marketing. | 05-01 | 4 |
| **V-05** | Commission calculation and recurring contracts. | 05-02 | 2 |
| **V-06** | Customer portal / e-commerce order import with duplicate-order prevention and integration failure logging. | 05-04 | 1 |

### WS-7 · Purchasing and imports (§06) — 16 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **P-01** | Requisition → RFQ → supplier comparison → approved order chain (`purchase_requisitions`, `rfqs`, `supplier_quotes`). | 06-01 | 5 |
| **P-02** | Three-way matching (order / receipt / invoice) with configurable tolerances and exception approval. | 06-02 | 4 |
| **P-03** | Duplicate supplier-invoice detection on supplier + reference; supplier returns and debit notes. | 06-02, 06-04 | 3 |
| **P-04** | Import costing extensions on landed costs: freight, insurance, duties, brokerage, non-recoverable taxes; allocation by value, quantity or weight; late cost adjustments. | 06-03 | 3 |
| **P-05** | Supplier performance, expected-date tracking, partial receipts, payables schedules and advances. | 06-01, 06-04 | 1 |

### WS-8 · Inventory and warehouse (§07) — 20 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **I-01** | `valuation_layers` for FIFO alongside the existing weighted average (already implemented in the inventory service); policy per product. | 07-03 | 5 |
| **I-02** | `serial_numbers` and `batches` with expiry, warranty and duplicate-assignment prevention. | 07-01 | 5 |
| **I-03** | True concurrency: atomic availability update / row lock inside one transaction; test two simultaneous reservations of one unit — exactly one succeeds. Requires the server-side engine (D-01). | 07-05 | 3 |
| **I-04** | Negative stock blocked by default with a controlled, reviewed exception path. | 07-03 | 1 |
| **I-05** | Blind counts, variance approval, stock aging, slow-moving report, reorder recommendations, bin locations, goods in transit, technician-held stock. | 07-04, 07-02 | 4 |
| **I-06** | Inventory quantity **and value** reconciled to the ledger in a scheduled check (P-2 safe). | 07 acceptance | 2 |

### WS-9 · Banking, cheques and treasury (§08) — 14 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **B-01** | `bank_accounts` and `bank_transactions`; statement import (CSV/OFX) and reconciliation workflow on top of the existing reconciliation table. | 08-01 | 5 |
| **B-02** | Extend the solid cheque state machine with endorsement, custody history and maturity alerts; accountant-approved posting rule per transition. | 08-02 | 3 |
| **B-03** | Collections: promised-payment dates, collection assignments, overdue reminders, disputed balances, installments. | 08-03 | 3 |
| **B-04** | Cash-flow forecast from expected receipts, supplier payments, payroll, taxes and commitments — with uncleared cheques kept separate from actual cash. | 08-04 | 3 |

### WS-10 · HR and payroll (§09) — 14 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **H-01** | `payroll_rules` table, effective-dated: contribution bases, caps, exemptions, employer/employee shares, income-tax bands, employee eligibility. No statutory number in code. | 09-02 | 5 |
| **H-02** | Payroll lifecycle: draft → validate → approve → payslip → payment export → posting; duplicate-run prevention and unauthorized salary-change blocking. | 09-03 | 4 |
| **H-03** | Retroactive corrections and accountant-approved end-of-service calculations. | 09-02 | 3 |
| **H-04** | Attendance depth on the existing biometric log: duplicate punches, shifts, holidays, missing punches, approved corrections; restrict employee-data access. | 09-04, 09-01 | 2 |

### WS-11 · Projects, tenders and field service (§10) — 18 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **R-01** | `project_tasks`, `project_costs`, timesheets, material requests, subcontractors, change orders, handover documents. | 10-02 | 6 |
| **R-02** | Project accounting: budget vs committed vs actual, progress billing, retention, advances, work in progress, revenue recognition per approved policy. | 10-03 | 6 |
| **R-03** | `project_costs` rolled up so project margin is computed from ledger postings, never from a separate total. | 10-03 acceptance | 3 |
| **R-04** | Tender/BOQ depth on existing BOQ items: version history, supplier quotations, bid deadlines, tender guarantees, approval. | 10-01 | 2 |
| **R-05** | Field service on existing work orders: checklists, customer signature, warranty, SLA tracking, technician dispatch. | 10-04 | 1 |

### WS-12 · Additional commercial modules (§11) — 20 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **M-01** | POS: cashier shifts, cash reconciliation, returns, discounts, receipt printing, payment methods, compliant offline policy. | 11-01 | 5 |
| **M-02** | Fixed assets: impairment, revaluation, transfers, disposal, depreciation books, GL reconciliation. | 11-02 | 4 |
| **M-03** | Manufacturing: BOM versions, work orders, consumption, labour/overhead, scrap, work in progress, finished goods, production variance. | 11-03 | 5 |
| **M-04** | E-commerce: catalog, stock sync, order import, payment reconciliation, shipping, returns. | 11-04 | 4 |
| **M-05** | Document management, quality inspection, fleet expenses, subscription contracts and recurring billing. | 11-05 | 2 |

### WS-13 · Platform (§12) — 15 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **X-01** | Embedded store → server-side relational engine: schema port, `DECIMAL(24,8)` money columns, UUID primary keys, tenant-aware composite foreign keys, indexes on tenant/date/status. Data migration script with control-total validation. Forward-only, re-runnable (P-1). | 12-01, 13-05 | 6 |
| **X-02** | Outbox relay on the scheduler (P-2), idempotency keys, and a rule that no external HTTP call happens inside an open transaction. No long-running worker assumed. | 12-04, 04-04 | 3 |
| **X-03** | CI/CD: lint + migration dry run + full test suite + isolation suite on every push; separate dev/staging/production configuration; documented rollback by re-deploy. | 12-03 | 3 |
| **X-04** | Structured logs with correlation IDs, `/health` endpoint, error monitoring, queue-depth and posting-failure counters. | 12-04 | 2 |
| **X-05** | Module boundary enforcement: forbid direct ledger writes outside the journal service (static check in CI + review rule). | 12-02 | 1 |

### WS-14 · Data model completion (§13) — 14 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **DM-01** | Add the missing entities listed in §6, in dependency order, each with `tenant_id`, `company_id`, `created_at/by`, `updated_at/by`, `status`, `version`. | 13-01…13-04 | 6 |
| **DM-02** | Composite tenant-aware foreign keys, unique document sequences (the sequence table exists) and unique source posting keys at database level. | 13-05 | 3 |
| **DM-03** | Optimistic concurrency for drafts (`version` column, 409 on stale write); tenant scoping enforced in query builders, backed by the isolation suite (P-5). | 13-05, 14-02 | 3 |
| **DM-04** | ERD + data dictionary deliverables (feed `19-04`). | 13 acceptance | 2 |

### WS-15 · API and contracts (§14) — 16 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **API-01** | Real `/api/v1` surface: auth, companies, customers, suppliers, products, accounts, journals, reports, tax, sales, purchases, inventory, banking, projects, payroll, e-invoicing, analytics, ai, audit. Today `openapi.json` documents 4 read-only endpoints. | 14-01 | 7 |
| **API-02** | Contract discipline: validation, pagination, filtering, sorting, structured errors, correlation ID, tenant context, scoped credentials. | 14-02 | 3 |
| **API-03** | Explicit action endpoints for submit/approve/post/reverse/cancel (pairs with L-04). | 14-02 | 2 |
| **API-04** | Signed webhooks, retry policies, mapping versions, reconciliation dashboards. | 14-04 | 2 |
| **API-05** | Automated contract tests: unauthorised access, stale version, duplicate request. | 14 acceptance | 2 |

### WS-16 · Reporting, UX and AI (§16) — 12 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **U-01** | Executive dashboard whose every metric names its definition, date range and source and drills to transactions; add cheque maturities, tax exceptions, rejected invoices. | 16-01 | 3 |
| **U-02** | RTL/LTR polish, keyboard navigation, global search, saved filters, configurable columns, bilingual print templates, accessible forms. | 16-02 | 4 |
| **U-03** | AI assistants with **scoped read tools only**, citations to underlying records, forecasts labelled as forecasts. | 16-03 | 3 |
| **U-04** | AI controls: no unrestricted SQL, no autonomous posting/filing/payment/approval, human confirmation, prompt-injection defence, sensitive-data redaction, tenant isolation test. | 16-04 | 2 |

### WS-17 · Test harness and release gates (§17) — 22 d

Tests live inside each workstream. This workstream supplies the harness and the evidence system. Sprint 0 created the unit harness; the feature suite, fixtures and automation remain.

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **Q-01** | Complete the harness: feature suite directory, database fixtures for every core entity, an in-memory test database, and a suite that runs in CI. | 17 | 5 |
| **Q-02** | Golden-case suite (§7) — accountant-approved numbers, one test per case, traceable to a spec clause. | 17-01, 17-02 | 8 |
| **Q-03** | Non-functional: tenant isolation (with S-08), permissions, load to p95 < 2 s under agreed pilot load, backup/restore drill, accessibility, Arabic/English, vulnerability scan. | 17-04 | 6 |
| **Q-04** | Release-gate automation: a CI job that fails if any critical test fails or if a critical/high defect is open; evidence bundle per release. | 17-05 | 3 |

### WS-18 · Documentation and handover (§18, §19, §20) — 8 d

| ID | Ticket | Spec | Est |
|---|---|---|---|
| **DOC-01** | BRD, detailed SRS, accounting posting manual, Jordan tax manual, permissions matrix, workflow manual. | 19-04 | 3 |
| **DOC-02** | API specification (from API-01), ERD, data dictionary, test plan and evidence index. | 19-04, 14 acceptance | 2 |
| **DOC-03** | Migration manual and cutover/rollback rehearsal: chart of accounts, customers, suppliers, products, opening balances, open invoices, stock quantities and values, cheques — with duplicates and control totals validated. | 19-02 | 2 |
| **DOC-04** | Security manual, deployment runbook, support severity levels and response targets, dated legal requirements matrix index. | 19-04, 19-05, 20-04 | 1 |

**Total effort ≈ 311 developer-days.** Two developers ≈ 8–9 months; one developer ≈ 15 months. This is consistent with §18's own 12-month indicative plan and should not be compressed by cutting tests — that is exactly how the current 43% happened.

---

## 6. Data model delta

67 tables exist. These entities from `13-01`…`13-04` do not, or exist under a name that will not survive an ERD review. Each is a ticket under DM-01.

| Missing / misnamed | Spec | Why it blocks a clause |
|---|---|---|
| `companies`, `branches` | 13-01 | `15-01` requires permissions scoped by company and branch; only tenants exist |
| `roles`, `permissions`, `role_permissions`, `user_roles` | 13-01, 15-01 | Permissions cannot be enforced without them (S-02) |
| `fiscal_periods` | 13-01 | Period locks are currently fiscal-year granularity only (A-01) |
| `exchange_rates` | 13-01 | Foreign-currency postings have no dated rate source (`02-02`, `03-02`) |
| `stock_balances`, `valuation_layers` | 13-02 | FIFO and per-location balances (`07-03`) |
| `serial_numbers`, `batches` | 13-02 | Serial/batch/expiry tracking (`07-01`) |
| `quotations`, `sales_orders`, `sales_invoices`, `purchase_order_lines` | 13-02 | Quote-to-cash chain (`05-02`); invoices are a flat table with no order lineage |
| `tax_codes`, `tax_rates`, `tax_rules`, `tax_transactions` | 13-03 | The whole of §03 (T-01…T-06) |
| `einvoice_submissions`, `einvoice_responses` | 13-03 | Submission audit separate from the outbox (J-03) |
| `bank_accounts`, `bank_transactions` | 13-03 | Statement import and reconciliation (`08-01`) |
| `project_tasks`, `project_costs` | 13-03 | Project accounting (`10-02`, `10-03`) |
| `contracts`, `attendance` | 13-03 | Employee contracts (`09-01`); attendance is a biometric log only |
| `payroll_rules` | 13-03 | Effective-dated statutory payroll (H-01) |
| `approval_logs` | 13-04 | Maker-checker evidence (`14-03`) |
| `integration_jobs`, `outbox_events` | 13-04 | Transactional outbox (§12-04, §04-04) |
| `subscriptions`, `plans`, `billing` | 13-04 | Commercial model (`19-01`) |
| `attachments` | 13-04 | Document management (`11-05`) |

**Renames to consider** (lower risk than they look, but do them in the same migration as X-01): `invoices` → `sales_invoices` with a view, `asset_depreciation_runs` → `depreciation_entries`, `biometric_attendance_logs` → `attendance_punches`.

---

## 7. Golden-case test suite (§17)

These are the acceptance tests. The numbers come from the spec itself, so they are not negotiable. Each is one automated test with a spec clause in its name. GC-01 and GC-02 are written; GC-11 is blocked on S-02.

| ID | Case | Expected result | Spec |
|---|---|---|---|
| **GC-01** | ✅ Sale of JOD 1,000 + 16% tax, cost 600 | DR AR 1,160 · CR revenue 1,000 · CR output tax 160 · DR COGS 600 · CR inventory 600 · both sides total 1,760 | 02 acceptance |
| **GC-02** | ✅ Inclusive price 116 at 16% | Base 100, tax 16 | 03 acceptance |
| **GC-03** | Unbalanced journal | Rejected, no rows written | 02-02 |
| **GC-04** | Posting into a closed period | Rejected with the period identified | 02-02, 02-04 |
| **GC-05** | Edit a posted entry | Refused; correction only via a linked reversal that nets to zero | 02-02 |
| **GC-06** | Partial payment and aging | Balance reduced exactly; the invoice appears in the correct aging bucket | 02-03, 08-03 |
| **GC-07** | Cheque lifecycle incl. bounce | Received → deposited → returned reverses the collection posting; custody history intact | 08-02 |
| **GC-08** | Representative payroll case | Net pay, employee liability and employer cost match the accountant-approved sheet | 09 acceptance |
| **GC-09** | Transfer + count variance + landed cost | Inventory quantity **and** value reconcile to the ledger afterwards | 07 acceptance |
| **GC-10** | E-invoice accepted / rejected / timeout / duplicate | Correct terminal status each time; rejected never becomes accepted; timeout reconciles before resend; replay creates no second submission | 04 acceptance, 17-03 |
| **GC-11** | Tenant isolation + permissions | Tenant B cannot read Tenant A by id, list, report or API; salesperson cannot post; auditor cannot write | 15 acceptance |
| **GC-12** | Concurrent reservation | Two simultaneous requests for one unit: exactly one succeeds, stock never negative | 07-05 |

GC-03, GC-04 and GC-05 are cheap: the ledger already refuses them, the tests simply do not exist yet.

---

## 8. Phases and gates

| Phase | Weeks | Scope | Exit criterion | Spec gate |
|---|---|---|---|---|
| **0 · Ratify & establish evidence** | 1–2 | D-01…D-04 signed; traceability matrix; test harness + CI; S-01…S-05; GC-01/02/11 written | CI is red when a golden case breaks; the impersonation hole is closed | **G1** |
| **1 · Financial core** | 3–10 | WS-1 complete, WS-2, WS-3, WS-4, X-01 (server-side engine) | Every P0 financial transaction balances end-to-end; tax rules are effective-dated | **G2** |
| **2 · Compliance & supply chain** | 11–18 | WS-5, WS-7, WS-8 | Accepted, rejected, timeout, duplicate and outbox-recovery evidence; inventory reconciles to ledger | **G3** |
| **3 · Revenue & treasury** | 19–24 | WS-6, WS-9, WS-15 | Quote-to-collection traced end-to-end; cheque and bank reconciliation pass | — |
| **4 · P1 modules** | 25–34 | WS-10, WS-11, WS-12 (POS, assets), WS-16 | Each module posts through the common ledger and passes its end-to-end test | — |
| **5 · P2, hardening, handover** | 35–42 | WS-12 rest, WS-17, WS-18, security review, pilot parallel run | Signed production approval, zero critical/high defects | **G4** |

A phase does not start until the previous gate's evidence exists. This is the mechanism that prevents a second 43%.

---

## 9. Risks

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| "100%" is interpreted as shipping features, tests get skipped again | High | Fatal — repeats the current state | The 50%-without-a-test rule (§2.1) makes skipping tests visibly cost points |
| The platform decision is revisited late, after Phase 1 | Medium | 9–14 months lost | Ratify in week 1, in writing (D-01) |
| Statutory values are guessed while awaiting D-02 | Medium | Wrong filings, legal exposure | Rates ship unset; the payroll service's refusal pattern is the template |
| Data migration breaks money arithmetic | Medium | Silent rounding differences | GC-01/GC-02 run against both stores during the port; control totals compared |
| Scheduled-only background work misses a run | Medium | Unsent invoices, stale balances | Every job is idempotent and resumable (P-2); backlog age exposed as a metric (X-04) |
| The official e-invoicing schema changes mid-build | Medium | Rework of WS-5 | Isolate the adapter; version the payload mapper (`04-02`, `14-04`) |
| No cache service, so every page hits the database | Medium | Slow reporting screens | Query-level budgets, pagination, materialised summary tables; never rely on a warm cache (P-4) |
| One developer, 311 days, no runway | High | Project stalls at 70% | Scope D-03 to P0+P1 first; a documented, signed 85% is better than an unfinished 100% |

---

## 10. Sprint 0 — the next ten things to do

Two weeks. No new features. Everything here is either a signature or a defect fix. Items 3–7 and 10a are done.

1. **Sign D-01.** Write the platform decision record (path: `docs/adr/`), stating the platform is fixed, that §12's intent is honoured, and that two clauses are met by the mechanisms in Appendix A.
2. **Commission D-02.** Send the §03/§09 rule list to the accountant; the deliverable is a dated table of rates, bases, caps and effective dates.
3. ✅ **Create the test harness.** Test configuration, `tests/Unit`, `tests/Feature`, a suite that runs in CI.
4. ✅ **Write GC-01, GC-02, GC-11.** GC-11 remains blocked until S-02 exists.
5. ✅ **Close S-01.** Administrative check on the user-switch routes plus an audit row per switch.
6. ✅ **Close S-03.** Delete the tenant fallback; return 403.
7. ✅ **Close S-04 and S-05.** Hash the OTP and stop logging it; encrypt integration secrets.
8. **Build the traceability matrix.** One row per sub-requirement (100 rows), columns: clause, requirement, status, test, evidence link, owner. This becomes the single source of truth for the percentage.
9. **Re-baseline.** Recompute the score with the matrix and publish the number; expect 40–48.
10. **Start X-01 spike.** Stand up the server-side engine locally and migrate three tables to prove `DECIMAL(24,8)` and UUID keys before committing to the full port.

---

## 11. What 100% will and will not mean

**It will mean** every one of the 100 sub-requirements is implemented, has a named test, and has an evidence artifact a stranger can inspect. Any future change that breaks a golden case fails CI before it reaches production.

**It will not mean** the system is legally certified. Five items in §2.3 depend on people outside engineering: a signed legal matrix, accountant sign-off, an independent penetration test, live integration credentials and a pilot parallel run against legacy balances. Engineering's obligation is to make each of those a one-day exercise for the person who owns it — a report that prints the reconciliation, a golden-case sheet that prints with the numbers, an audit log that answers "who approved this and when".

**The honest headline:** the current 43% is not 43% of the work remaining. Roughly half the missing points are *evidence and governance*, which are cheaper per point than the modules still to be built. The first 20 points (≈ 6 weeks) are the fastest the score will ever move; the last 20 are the slowest.

---

## Appendix A — Clause adaptations on the fixed platform

Two spec clauses prescribe a mechanism the platform cannot supply. The requirement is met by a different mechanism, and the substitute is what the acceptance test exercises. Both must appear in the platform decision record, or they count as undocumented deviations.

| Spec | Prescribed by the spec | Met on this platform by | How it is proven |
|---|---|---|---|
| **12-04** | A broker and dedicated long-running workers for background jobs | Transactional outbox table + scheduled relay (P-2), idempotency keys, resumable jobs, exponential backoff, backlog-age metric | GC-10 plus a test that kills the relay mid-batch and asserts no duplicate submission and no lost event |
| **13-05** | Database-level row security | Tenant-scoped query builders, composite tenant foreign keys, database constraints, hard 403 on missing context, append-only audit | GC-11 plus the isolation suite (S-08) covering every list, detail, report and API route for two tenants |

Nothing else in §12 is waived: modular monolith, explicit service interfaces, no cross-module ledger writes, idempotency, structured logs, correlation IDs, health checks, and no external HTTP inside an open transaction are all satisfied as written.

---

**Approval** Prepared by Engineering · Reviewed by Product · Platform decision D-01 due week 1 · Accountant engagement D-02 due week 2.
