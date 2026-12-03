# Watheeq ERP — Gap Report: Everything Missing to Reach 100%

**Document** GAP-100 · **Version** 1.0 · **Date** 2 December 2026
**Reference** Jordan ERP Master Software Requirements & Development Specification **v2.0** (26 Nov 2026) + Visual Guide **v3.0**
**Audience** The implementing engineer or AI agent that will close these gaps, and the QA reviewer who will accept the work.
**Headline** Audited score **≈ 59 / 100**. Estimated remaining build effort **≈ 277 developer-days** (plus ≈ 7 days of phase contingency). Nothing in this report requires changing the implementation language or the database engine.

**Document hashes for verification** — spec (markdown) `fc70358e49fb424bf7138a2d8a31a71b61a0dd32058b5b078a27a35360eb5e8c`, spec (pdf) `65a5b9a9596b43a0755c146e1456252caa07c609ef9effccc6c0a3410de4bfa8`. If the implementing agent is working from a different revision of the specification, every clause reference below must be re-checked before work starts.

---

## 0. How to use this document

This is a **work order**, not a strategy memo. Every gap below is written so that it can be executed without re-reading the whole system.

All file paths are relative to the **application directory** — the project folder inside the repository, i.e. the one that contains `app/`, `config/`, `database/` and `resources/`. Paths are given exactly as they exist so the cited file can be opened without guessing; the extension is an artefact of the fixed platform and is not up for review.

### 0.1 Reading the item IDs

| Prefix | Meaning |
|---|---|
| `B-nn` | **Blocker.** Must be closed before any other work. Something is wrong *right now*. |
| `CT-nn` | **Cross-cutting defect.** One bug that appears in many files; fixing it is a find-and-replace with a test. |
| `W-nn` | **Work order.** A scoped unit of build work with acceptance criteria and a named test. |
| `DM-nn` | **Data-model item.** Schema-level work. |
| `GC-nn` | **Golden case.** Accountant-grade acceptance test with fixed numbers. |
| `N-nn` | **Non-code item.** Signature, document or external engagement. |

Every work order carries: the spec clause it closes, the current state with file evidence, the build steps, the acceptance criteria, and the test that must exist before it is called done.

### 0.2 The rule that decides whether an item is done

An item is done only when **all four** are true:

1. The behaviour is implemented in the application.
2. An automated test exercises it and fails if the behaviour is removed.
3. The test passes in the same command the CI pipeline runs.
4. The traceability row (§12) names the clause, the test and the file.

An item that is implemented but untested is worth **half** its points by the scoring rule in §2. This is deliberate: it is exactly how the system reached 59% while looking complete from the inside.

### 0.3 Rules of engagement for the implementing agent

- **Do not** rename modules, restructure directories, or reformat files you are not changing.
- **Do not** delete or weaken an existing test to make a change pass. If an existing test is wrong, say so and change it in its own commit with the reasoning.
- **Do not** add a dependency for something the platform already does.
- **Do not** touch the implementation language or the database engine. Both are fixed (§1). No item here needs either to change.
- **Do not** commit to `main` directly. One branch per phase, one commit per work order ID.
- **Do** write the test in the same commit as the behaviour.
- **Do** keep every user-facing string bilingual — see `CT-05`.
- **Do** stop and report if the specification you have been given does not match the clause numbers used here.

### 0.4 Order of work

`B` → `CT` → `W` in phase order (§11). Do not start Phase 2 while any Phase 1 golden case is red. The phase gates are the mechanism that stopped the last two attempts from converging; skipping them is how the score reached 59% without anyone noticing.

### 0.5 What "complete" means here, and how far the granularity goes

This document is complete at **clause level** and at **screen level**. It is not exhaustive at **line level**, and no honest audit of 43 application files, 138 named routes and 84 tables can be, in a document a person will read.

| Level | Covered? | Where |
|---|---|---|
| Every specification clause, `01-01` through `20-05`, including sub-clauses | **Yes — 84 requirement rows**: 83 numbered clause rows, plus the single §18 row, plus the §15 acceptance row; `20-01`…`20-03` share one row | §5, one row per requirement |
| Every module in the running system, including those the specification never names | **Yes — all of them** | Appendix C, one row per module |
| Every screen with a `GET` route, mapped to a clause and a work order | **Yes — 88 `GET` declarations** | Appendix C.2 |
| Every route that is built but cannot be reached by a user | **Yes — 7 screens** | `CT-06`, Appendix C.3 |
| Every table that exists, and every table that does not | **Yes — 84 present, 11 missing** | §3.3, §8 |
| Every service, controller and command file | **Yes — named where a defect lives in it** | §5, §6 |
| Every individual call site of a repeated defect | **No — counted, with the search that finds them** | `CT-02` (126 vs 83), `CT-03` (832), `CT-13` (148) |
| Every line of markup, every button, every label in 74 view files | **No** | Out of reach of a gap report; `W-57` and `W-56` replace the affected screens wholesale |

The last two rows are the honest limit. A defect that appears 126 times is one work order and one search, not 126 rows: duplicating it 126 times would make the file unreadable and would not make it more true. What the report does guarantee is that **no clause, no module and no unreachable screen is absent from it** — Appendix C is the proof, and it is checkable by enumerating the route table against it.

If you want to falsify this claim: run the two commands in Appendix C.4. Any route name, view file or module that does not appear in Appendix C is a hole in this document, and should be reported as such before any work starts.

### 0.6 What this document is not

It is a specification of the work, not the work. Reading it, or handing it to an agent, does not move the score: the score in §2 is earned only by code that exists and tests that pass. The honest reading of "does this report get us to 100%" has four answers, and only the first is yes.

| Question | Answer |
|---|---|
| Does it name every gap, every clause, every module, every screen and every file? | **Yes**, at the granularity stated in §0.5, and falsifiable by the commands in Appendix C.4. |
| Does the repository satisfy the specification after this document is written? | **No.** Nothing in the repository changed. 5 blockers and 21 cross-cutting defects are still present in the tree as it stands. |
| Can an agent close all 100 points by executing this document? | **No — not all of it.** `W-01`…`W-70` are executable. The seven non-code items in §10 (`N-01`…`N-07`, including the signed legal matrix, the independent security review and stakeholder sign-off) require a named human, an external party or a signature. Those points cannot be earned by an agent. |
| Is the clause numbering guaranteed to match the specification? | **Only for the revision hashed at the top of this file.** The specification is not in the repository, so the numbering cannot be re-derived here. If the hashes differ, stop and re-map before spending a day of work on a mis-referenced clause. |

So the accurate claim is: **this report is complete coverage of the gaps, and it reduces "reach 100%" to a checklist that an engineer or agent can execute clause by clause.** The 100% itself is the checklist being executed, tested and signed off — not the existence of the checklist.

---

## 1. Scope, and what is explicitly out of scope

### 1.1 In scope

Everything in this document. That is: 20 specification sections and every requirement row in §5 (84 of them), the 12 golden cases, the operational evidence that a release gate asks for, and the handover documents.

### 1.2 Out of scope — locked by contract

The delivery platform is a **contractual constant**. This report does not evaluate it, does not recommend replacing it, and does not schedule work to migrate away from it. **No item in this document requires a change of implementation language, framework, or database engine**, and none may introduce one.

Two clauses in the specification prescribe a mechanism this platform cannot supply. They are **adapted, not waived** — the requirement is met by a different mechanism and that mechanism is what gets tested. Both are recorded in Appendix A and must appear in the architecture decision record, or they count as undocumented deviations.

| ID | Constraint | What it forces in design |
|---|---|---|
| **P-1** | One server-side application, deployed by file transfer to a shared hosting account | No containers, no orchestration, no custom services, no root. Deploy = file sync + forward-only schema change. Every schema change must be re-runnable. |
| **P-2** | No long-running background workers or supervisors | Asynchronous work runs from scheduled invocations. Every job must be **resumable and idempotent**; it can be killed mid-run with no graceful shutdown. Latency is bounded by the schedule interval. |
| **P-3** | One server-side relational database, fixed-precision decimal storage | Money is fixed-precision decimal end to end. No floating point in any ledger path, ever. |
| **P-4** | No guaranteed in-memory cache service | Cache is an optimisation only. Correctness may never depend on a warm cache. |
| **P-5** | No database superuser rights and no server-side extensions | Row-level security is replaced by tenant-scoped query builders, composite tenant foreign keys, database constraints, hard 403 on missing tenant context, and an isolation suite that proves it. |
| **P-6** | Bounded disk and per-account resource limits | Attachments need quotas, retention and archive rules. Exports and backups stream rather than buffer. |

### 1.3 Also out of scope

- No new commercial features beyond what the specification lists.
- No rewrite of the accounting mathematics. The existing journal, posting, cheque and payroll services are sound; they are an asset, not a liability.
- No mobile client until the specification's mobile scope is confirmed in writing.
- No AI feature that can post, approve, file or pay without a human confirmation step.

---

## 2. The scoring model, and the current score

### 2.1 Scoring rule (mechanically recomputable)

- **20 sections × 5 points = 100 points.**
- Each section's 5 points divide **equally among its numbered sub-requirements**. A section with 6 sub-requirements gives 0.83 each; a section with 4 gives 1.25 each.
- A sub-requirement scores:
  - **0%** — missing, or present only as a table with no code path.
  - **50%** — implemented and manually demonstrable, but no automated evidence.
  - **100%** — **Verified**: code + passing automated test + inspectable evidence artifact.

**100% therefore means implemented *and verified*.** That is the only version of the number that survives an auditor, a second tenant, or a tax-rate change.

### 2.2 Current score by section

Recomputed from code inspection on 2 December 2026, after the lifecycle/outbox/permission fixes. The margin of error is roughly ±5 points; the traceability matrix in §12 replaces this table with a clause-by-clause register.

| § | Section | Pts available | Score | Gap |
|---|---|---|---|---|
| 01 | Scope & governance | 5 | 3.2 | 1.8 |
| 02 | Financial accounting | 5 | 3.0 | 2.0 |
| 03 | Jordan tax engine | 5 | 3.2 | 1.8 |
| 04 | E-invoicing | 5 | 3.4 | 1.6 |
| 05 | Sales & CRM | 5 | 3.0 | 2.0 |
| 06 | Purchasing & imports | 5 | 3.2 | 1.8 |
| 07 | Inventory & warehouse | 5 | 3.0 | 2.0 |
| 08 | Banking & cheques | 5 | 3.4 | 1.6 |
| 09 | HR & payroll | 5 | 3.0 | 2.0 |
| 10 | Projects & field service | 5 | 2.4 | 2.6 |
| 11 | Additional modules | 5 | 2.8 | 2.2 |
| 12 | Architecture | 5 | 3.2 | 1.8 |
| 13 | Data model | 5 | 3.6 | 1.4 |
| 14 | API & workflow | 5 | 2.2 | 2.8 |
| 15 | Security & privacy | 5 | 3.6 | 1.4 |
| 16 | Reporting, UX & AI | 5 | 2.6 | 2.4 |
| 17 | Testing & release gates | 5 | 2.2 | 2.8 |
| 18 | Roadmap & staffing | 5 | 3.0 | 2.0 |
| 19 | Commercial, migration, handover | 5 | 2.4 | 2.6 |
| 20 | References & open decisions | 5 | 2.4 | 2.6 |
| | **Total** | **100** | **≈ 59** | **≈ 41** |

**A note on the number, added after `CT-15…CT-21` were found.** Those seven defects sit inside sections 02, 12, 13, 15 and 17, and they make each of those sections slightly worse than the table above records: the module gate that denies only cashiers (`CT-17`) means §15 is closer to 3.2 than 3.6, and the two-decimal money columns (`CT-16`) are a schema fact, not a display one. Read **≈59 as an upper bound and ≈57 as the likely figure.** The table is left as originally computed so that the earlier estimate can be compared with the register once `W-07` exists; the register, not this table, is the number that counts from Phase 0 onward.

### 2.3 The shape of the remaining 41 points

| Category | Points | Character |
|---|---|---|
| Evidence and governance (tests, traceability, approvals, documents) | ≈ 16 | Cheap per point, high leverage, no new modules |
| Configurability and correctness (timezone, decimals, lifecycle, tax snapshot, reconciliation) | ≈ 9 | Small diffs across many files; the highest defect-risk area |
| Depth inside modules that already exist (payroll rules, project costing, bank accounts, serials, requisitions) | ≈ 11 | Tables exist, wiring does not |
| New modules and surfaces (API, attachments, subscriptions, contracts) | ≈ 5 | Straight-line build work |

The first 20 points are the fastest the score will ever move. The last 20 are the slowest.

---

## 3. Verified baseline — what is actually there

This section exists so the implementing agent does not rebuild what already works, and so nobody argues about the starting number.

### 3.1 Inventory

| Measure | Value | How it was counted |
|---|---|---|
| Application source files | 43 | all files under `app/` |
| Schema migrations | 34 | files in `database/migrations/` |
| Tables created | 84 | `Schema::create` occurrences across migrations |
| Views | 74 | files under `resources/views/` |
| Web routes | 157 | `Route::` occurrences in `routes/web.php` |
| Routes with explicit permission middleware | 9 | `EnforcePermission` occurrences in `routes/web.php` |
| Routes using `can:` gate middleware | 0 | none — the gate middleware is not used anywhere |
| Automated tests | 21 tests / 47 assertions, all passing | suite run |
| Test files | 8 unit files, **0 feature files** | `tests/Unit`, `tests/Feature` absent |
| Golden cases implemented | 5 of 12 | GC-01, 02, 03, 04, 11 |
| Money formatted to 2 decimals | 126 occurrences | `number_format(…, 2)` |
| Money formatted to 3 decimals | 83 occurrences | `number_format(…, 3)` |
| Dominant brand colour | `#1F2E4A` | 832 occurrences |
| Named application routes | 138 `erp.*` names, 157 declarations in total | `->name(` in `routes/web.php` |
| Controllers | 14 files (plus one shared concern) | `app/Http/Controllers/*.php` |
| Service classes | 22 | `app/Services/` |
| Screens | 74 view files, 88 `GET` declarations | `resources/views/`, `routes/web.php` |
| Seeders | 2 — `DatabaseSeeder`, `UserSeeder` | `database/seeders/` |
| Screens reachable by URL only | 7 | Appendix C.3 |
| Translation catalogues | **0 — no `lang/` directory exists** | `lang/` absent; every string is inline in a view or controller |
| Foreign-key columns | 44 `foreignId`, 43 `constrained` → **≈ 39 integer reference columns carry no FK** | Appendix E.1 |
| Money columns by precision | `decimal(15,2)` ×65, `decimal(15,3)` ×52, plus 10 columns at six other precisions (three of them `decimal(19,3)`) | Appendix E |
| Paginated list views | **1** of 88 `GET` screens | `paginate(` count across `app/Http/Controllers/` |
| Largest controller | `ErpController` — 2,834 lines, 125 public methods | 67% of all 188 controller methods |
| Other 13 controllers combined | 63 public methods | `Pos` 12, `Admin` 9, `ApiV1` 9, `Auth` 7, `Reports` 7, `JoFotara` 6, `FieldService` 3, `Banking` 2, `Crm` 2, `LandedCost` 2, `Manufacturing` 2, `SalesOrder` 2, base 0 |
| Controllers containing a `catch` block | 1 of 14 | 22 `catch` sites, all in `ErpController`, 8 of which catch `\Throwable` |

### 3.2 What genuinely works and must not be broken

| Capability | Evidence | Why it matters |
|---|---|---|
| Balanced-journal enforcement and double-entry posting | journal service + GC-01/GC-03 | The core guarantee. Everything else is built on it. |
| Cost of goods sold posting on sale | GC-01 (DR COGS 600 / CR inventory 600) | Inventory and ledger already agree on the happy path. |
| Inclusive-price tax extraction | GC-02 (116 → base 100, tax 16) | Correct rounding at 16%. |
| Closed-period rejection | GC-04 | Period guard exists, at fiscal-year granularity. |
| Cheque state machine | cheque service + `cheque_movements` | Closest module to fully conformant. |
| Effective-dated tax rule lookup | `app/Services/Accounting/TaxEngineService.php` reads `tax_codes` joined to `tax_rules` filtered by `effective_from` / `effective_to`, latest wins | §03-01 is substantially implemented at the data layer. |
| FIFO valuation layers | `app/Services/Accounting/FifoInventoryService.php` against `valuation_layers` | §07-03 has its mechanism. |
| Document status column and lifecycle write | `approval_logs` written by `app/Services/Accounting/ApprovalService.php`; `document_status` migration | The lifecycle has a place to live now. |
| Transactional outbox relay | `app/Console/Commands/ProcessJoFotaraOutbox.php` with `pending → sending → accepted / rejected / dead / retry_scheduled`, exponential backoff, `dead` at 5 attempts, scheduled every minute without overlap | §04-04's transport half exists. |
| Fail-closed tenant resolution | `app/Http/Middleware/EnforcePermission.php` returns 403 when user or tenant context is absent | The silent first-tenant fallback is gone. |
| Two-tenant isolation test | `tests/Unit/LedgerAndIsolationTest.php` | §15's executable form exists, at unit scope only. |
| hashed OTP, encrypted integration credentials | security services | §15-02 and §15-03 partly closed. |

### 3.3 What exists as schema but has no code path

Verified by searching every non-migration file for the table name: **zero application references**. These are the highest-return fixes in the report, because the hard part (the model) is already done.

| Table | Migration | Consequence |
|---|---|---|
| `fiscal_periods` | `2026_12_01_170000_phase1_financial_core` | §02-04 period close is still fiscal-year grain; nothing reads sub-periods. |
| `payroll_rules` | `2026_12_01_200000_phase4_p1_modules_ai` | Statutory payroll values are not read from the rules table; §09-02 unverified. |
| `serial_numbers` | `2026_12_01_180000_phase2_compliance_supply_chain` | §07-01 serial tracking is a table with no behaviour. |
| `project_costs` | `2026_12_01_200000_phase4_p1_modules_ai` | §10-03 project margin is not computed from ledger postings. |
| `quotations`, `sales_orders` | phase 3 modules | Tables exist; no quote → order → delivery → invoice chain is enforced. |
| `purchase_orders`, `goods_receipt_notes` | phase 2 modules | Three-way matching route exists; lineage is not proven by test. |
| `bank_transactions`, `bank_reconciliations` | phase 3 modules | Reconciliation screen exists; statement import does not. |
| `manufacturing_boms`, `manufacturing_vouchers` | phase 4 modules | BOM/work-order tables, no consumption or variance posting. |
| `pos_shifts`, `pos_campaigns` | earlier modules | Shift cash reconciliation is not a tested workflow. |
| `roles`, `permissions`, `role_permissions`, `user_roles` | `2026_12_01_160000_create_rbac_tables` | RBAC tables exist; only 9 of 157 routes consult them. |
| `tax_declarations` | phase 1 module | Declaration table exists; no draft-return generation path. |
| `fixed_assets`, `asset_depreciation_runs` | earlier modules | Depreciation runs exist; impairment, revaluation and disposal are not covered by test. |

**The 84-table count is not a strength on its own.** For 12 tables it is a liability: they look like delivered scope in a demo and behave like nothing in an audit. Every row above becomes a work order in §7.

---

## 4. Blockers — close these before anything else

These are not gaps in scope. They are defects in the current working tree that make every other number in this report unverifiable.

### B-01 · The working tree contains uncommitted fixes `[CRITICAL]`

**Current:** `git status` at audit time:

```
 M app/Http/Middleware/EnforcePermission.php
 M app/Services/Accounting/ApprovalService.php
 M routes/console.php
?? database/migrations/2026_12_01_230000_add_document_status_lifecycle.php
?? docs/
?? public/live_audit.php
?? tests/Unit/DocumentLifecycleAndOutboxTest.php
```

**Why it is a blocker:** the continuous integration pipeline runs from the committed tree. It therefore runs **14 tests, not 21**. Three of the five fixes this quarter — fail-closed tenancy, document lifecycle write, scheduled outbox relay — exist only on one machine. A single `git checkout .` destroys them.

**Build:**
1. Delete `public/live_audit.php` (see B-02) **before** staging anything.
2. Stage exactly: the two modified files, `routes/console.php`, the lifecycle migration, and the lifecycle/outbox test. Do **not** stage `docs/` in the same commit.
3. Commit as one change with a message naming all three behaviours.
4. Confirm the pipeline runs 21 tests and is green. Paste the pipeline run link into the traceability register.
5. Commit `docs/` separately.

**Acceptance:** a fresh clone at `HEAD` passes 21 tests without any local file. `git status` is clean except ignored files.

**Test:** the pipeline itself is the test. Verify the run count, not just the green badge.

---

### B-02 · A token-gated audit endpoint sits in the public webroot `[CRITICAL — SECURITY]`

**Current:** `public/live_audit.php` — 51 lines, reachable by anyone on the internet, authorised by a query string `?token=watheeq_audit_2026`. It boots the application, prints database connectivity, configuration flags, and a 26-table inventory. Its own header comment reads *"DELETE THIS FILE AFTER TESTING"*.

**Why it is a blocker:** a static secret in a query string is logged by every proxy, browser history and referrer header. The endpoint enumerates the schema and configuration to an unauthenticated caller. This is a **High** finding on its own and would fail the independent security review outright.

**Build:**
1. Delete the file. Do not move it, do not rename it, do not gate it harder.
2. Replace its function with an authenticated, permission-gated diagnostics screen if diagnostics are genuinely needed.
3. Add a CI check that fails if any file in the public directory references application bootstrap or a database connection.
4. Rotate the token value, because it has been in a URL.

**Acceptance:** requesting the old path returns 404 from the web server, before the application is reached. No file in the public directory contains the string `DB_` or `env(`.

**Test:** a smoke test asserting 404 on that path, plus the CI grep check.

---

### B-03 · The newest test fabricates the schema it is meant to verify `[CRITICAL — FALSE EVIDENCE]`

**Current:** `tests/Unit/DocumentLifecycleAndOutboxTest.php` `setUp()` creates the `invoices` table itself, including a `document_status` column. The test therefore passes whether or not `2026_12_01_230000_add_document_status_lifecycle.php` exists, is correct, or was ever run on a real database.

**Why it is a blocker:** this is the exact failure mode the scoring rule in §2 exists to prevent. Seven green tests, zero evidence that the migration works. It also hides column-type and default-value mistakes.

**Build:**
1. Keep the unit tests for logic, but add one **schema test** that runs the real migrations on an empty database and asserts, per table (`invoices`, `vouchers`, `journal_entries`, `expenses`): the column exists, its type is a fixed-precision decimal or string as designed, its default is `draft`, and it is indexed if the queries need it.
2. Assert that a fresh migration run plus the golden-case suite passes — i.e. the test suite must be able to build the whole schema from migrations and nothing else.
3. Delete from the unit test's `setUp()` anything that the real migration already creates; the fabricated schema must not be able to mask a broken migration.

**Acceptance:** dropping every table and running the migration path, then the suite, is green. Deleting one column from the lifecycle migration turns at least one test red.

**Test:** `schema_matches_migrations` (feature scope, real migration run).

---

### B-04 · Test evidence is 8 unit files and no feature layer `[HIGH]`

**Current:** `tests/Unit` only. No HTTP-level tests. No test asserts a status code, a redirect, a validation error, a rendered figure or a permission denial through the middleware stack.

**Why it is a blocker:** every UI-level claim in this report is unproven, and 148 of 157 routes have never been exercised by a test.

**Build:** create the feature test layer, a fixture factory set for the core entities (tenant, user, account, product, contact, invoice), and an in-memory test database. This is `W-05`.

**Acceptance:** at least one HTTP test per module hub, asserting 200 for an authorised actor and 403 for a denied one.

---

### B-05 · The permission middleware is applied to 9 of 157 routes `[HIGH]`

**Current:** `routes/web.php` contains 157 route declarations; `EnforcePermission` appears 9 times; `can:` appears zero times. The middleware itself is now fail-closed, which is good — but it is simply not attached to most of the surface. `app/Http/Controllers/Admin` and the settings screens rely on controller-level role checks instead.

**Why it is a blocker:** §15-01 requires a permission matrix scoped by tenant, company, branch and action. Nine routes is not a matrix; it is a demo.

**Build:** attach the permission gate to every route group with an explicit permission name, and add the matrix test. This is `W-06`.

**Acceptance:** every route either carries an explicit permission or is on a short, documented public allowlist (login, health, assets). A test enumerates the route table and fails on any unclassified route.

---

## 5. Gap register — all 20 sections

Status legend: **0** = missing · **½** = implemented, no automated evidence · **✓** = verified by test. Only verified rows earn full points.

### §01 Scope & governance — 3.2 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 01-01 | Documented scope, in-scope and out-of-scope per module | ½ | No business requirements document in the repository. Scope exists only in conversation and in `docs/PRD-002`. |
| 01-02 | Stakeholder sign-off per phase | 0 | No sign-off record, no named approvers, no dates. |
| 01-03 | Governance: change control, defect severity, release approval | 0 | No change-control log; no severity definitions; no release approval artifact. |
| 01-04 | Jordan operating context: Asia/Amman time, JOD with 3 decimals, Jordanian fiscal year | ½ | Timezone is **UTC** (`config/app.php:68`); 126 money formats use 2 decimals. Both violate the clause. See `CT-01`, `CT-02`. |

### §02 Financial accounting — 3.0 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 02-01 | Chart of accounts, journals, double entry, control accounts | ✓ | GC-01, GC-03. Control-account mapping is partly hard-coded. |
| 02-02 | Document lifecycle `draft → submitted → approved → posted → reversed`, posted documents immutable | ½ | `document_status` column now exists and is written, but there is **no transition map** and **no immutability guard**, so `posted → approved` is representable. GC-05 does not exist. |
| 02-03 | Subledgers: allocation to invoice, partial payment, advances, write-off, aging | ½ | Aging and allocation are computed ad hoc; no write-off approval path; GC-06 missing. |
| 02-04 | Fiscal periods, period close/reopen, year-end, recurring, accruals, consolidation | 0 | `fiscal_periods` table exists with **zero code references**. Year-end close, retained-earnings carry-forward, recurring templates and consolidation do not exist. |
| 02-05 | Reports: GL, subsidiary ledger, trial balance, income statement, statement of financial position, cash flow, budgets, cost centres, project profitability, comparisons — each exportable and drillable | ½ | A reports screen exists; the statement of financial position, cash-flow statement, budget comparison and cost-centre reports are not a complete set, and none has a test or export assertion. |
| 02-06 | Fixed-precision money, currency-driven scale, documented rounding policy | ½ | Ledger arithmetic is sound, but display precision is inconsistent (126 × 2 dp, 83 × 3 dp) and no rounding policy is written down. |

### §03 Jordan tax engine — 3.2 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 03-01 | Effective-dated tax codes and rules; zero-rated vs exempt vs out-of-scope | ½ | `TaxEngineService` does effective-dated lookup correctly. Category distinctions are **not** enforced at posting time, and no test covers a rate change mid-period. |
| 03-02 | Mixed rates per line, discounts, returns, credit/debit notes, foreign currency | ½ | Per-line tax exists; returns and credit notes are not proven; foreign-currency tax has no dated rate source (`exchange_rates` missing). |
| 03-03 | Input tax: recoverable vs non-recoverable, import/customs evidence, allocation to cost | 0 | No recoverability flag on the tax transaction, no customs evidence store, no allocation logic. |
| 03-04 | Tax registers, draft returns, withholding, deductible/non-deductible reports, filing periods | ½ | `tax_declarations` table exists; no draft-return generation, no withholding, no filing-period configuration. |
| 03-05 | Rule snapshot preserved on every issued document; dated legal matrix | 0 | No `tax_transactions` table. A historical invoice cannot be re-explained after a rate change. No signed legal matrix. |

### §04 E-invoicing — 3.4 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 04-01 | Credentials secured, environment separation, rotation runbook | ½ | Credentials are encrypted; no rotation runbook, no proof that secrets are absent from logs and exports. |
| 04-02 | Payload mapping, versioned schema, validation before submission | ½ | Payload builder exists; no schema validation step and no versioned mapper. |
| 04-03 | Submission archive: payload, hash, response, timestamps, attempts, official identifiers, QR | ½ | `jofotara_outbox` holds the payload; no separate immutable submission/response archive. |
| 04-04 | Transactional outbox, retries, dedupe, **timeout reconciliation before any resend** | ½ | The relay and backoff exist. A timeout is written to `retry_scheduled` and **resent without reconciliation** — a direct violation of the clause's "do not assume government idempotency" requirement. No duplicate-submission key. GC-10 missing. |
| 04-05 | Reconciliation view: issued vs submitted, unsent and rejected alerts, approved returns | 0 | No reconciliation screen, no rejected-invoice alert anywhere in the interface. |

### §05 Sales & CRM — 3.0 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 05-01 | CRM: pipeline stages, activities, follow-ups, forecast, segmentation, consent | ½ | `crm_leads` exists; the CRM routes have **no navigation entry**, so the module is effectively hidden. No activity history, forecast or consent model. |
| 05-02 | Quote → order → delivery → invoice → payment → return, with versioning and validity | ½ | `quotations` and `sales_orders` tables exist; the chain is not enforced and no test proves lineage from an invoice back to an order. |
| 05-03 | Credit limit, overdue block, margin floor, discount thresholds, role separation | ½ | Credit fields exist; hard/soft block behaviour is untested and not applied at both order and invoice. |
| 05-04 | Customer portal / e-commerce order import with duplicate prevention | 0 | `ecommerce_orders` exists; no import path, no duplicate-order guard, no failure log. |

### §06 Purchasing & imports — 3.2 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 06-01 | Requisition → RFQ → supplier comparison → approved order | 0 | `purchase_requisitions`, `rfqs`, `supplier_quotes` tables **do not exist**. `purchase_orders` exists with no upstream chain. |
| 06-02 | Three-way matching with configurable tolerances, duplicate-invoice detection | ½ | A matching route exists; tolerances are not configurable, exceptions have no approval path, duplicate supplier-invoice detection is absent. |
| 06-03 | Landed cost: freight, insurance, duty, brokerage, non-recoverable tax, allocation by value/quantity/weight, late adjustments | ½ | `landed_costs` exists and has a route, but it **has no navigation entry** and its allocation basis and late-adjustment posting are untested. |
| 06-04 | Supplier returns, debit notes, performance, partial receipts, advances, payables schedule | ½ | Purchasing module covers orders and receipts; returns/debit notes and supplier scorecards are absent. |

### §07 Inventory & warehouse — 3.0 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 07-01 | Serial and batch tracking with expiry and warranty | 0 | `serial_numbers` table exists with **zero code references**; `batches` table does not exist. No duplicate-assignment prevention. |
| 07-02 | Multi-location stock, transfers, reservations, partial delivery | ½ | Transfers and dispatch exist; reservations and partial delivery against stock are not enforced by test. |
| 07-03 | Valuation: weighted average and FIFO, policy per product, negative stock blocked | ½ | `FifoInventoryService` and `valuation_layers` exist; per-product policy selection is not wired, and negative stock is not blocked by default. |
| 07-04 | Blind counts, variance approval, aging, slow-moving, reorder, bins, goods in transit | ½ | Stock count and transfers exist; variance approval, aging/slow-moving reports and bin locations do not. |
| 07-05 | Concurrency: atomic availability update, two reservations of one unit | 0 | No test. GC-12 missing. The service has no row-level guard proving exactly one winner. |

### §08 Banking & cheques — 3.4 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 08-01 | Bank accounts, statement import, reconciliation workflow | 0 | `bank_transactions` and `bank_reconciliations` exist; **`bank_accounts` does not**, and there is no statement import. |
| 08-02 | Cheque lifecycle incl. endorsement, custody history, maturity alerts, approved posting per transition | ½ | The state machine and `cheque_movements` are the strongest part of the system; maturity alerts and per-transition posting approval are missing. GC-07 missing. |
| 08-03 | Collections: promised dates, assignments, reminders, disputes, installments | ½ | Installment vouchers exist; collection assignment, reminders and dispute tracking do not. |
| 08-04 | Cash-flow forecast, uncleared cheques kept separate from actual cash | 0 | No forecast report. Uncleared cheques are not isolated from cash in the dashboard totals. |

### §09 HR & payroll — 3.0 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 09-01 | Employee file, contracts, documents, access restriction | ½ | Employee records and terminations exist; `contracts` table does not, and the contract tab in `resources/views/erp/hr/employee_editor.blade.php` is a UI placeholder. |
| 09-02 | Effective-dated statutory payroll rules; no statutory number in code | ½ | `payroll_rules` table exists with **zero code references**. Accrual, caps and income-tax bands are not read from it. |
| 09-03 | Payroll lifecycle draft → validate → approve → payslip → export → posting; duplicate-run prevention | ½ | `payroll_runs` exists; lifecycle states, approval and duplicate-run prevention are not proven. GC-08 missing. |
| 09-04 | Attendance depth on the biometric log: duplicates, shifts, holidays, missing punches, corrections | ½ | `biometric_attendance_logs` captures punches; duplicate/missing-punch rules and approved corrections are absent. |

### §10 Projects & field service — 2.4 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 10-01 | Tenders/BOQ: versions, supplier quotes, deadlines, guarantees, approval | ½ | `project_boq_items` exists; versioning, guarantees and approval are absent. |
| 10-02 | Project tasks, costs, timesheets, material requests, subcontractors, change orders, handover | ½ | `project_tasks` and `project_costs` exist, **`project_costs` has zero code references**; timesheets, change orders and handover documents do not exist. |
| 10-03 | Project accounting: budget vs committed vs actual, progress billing, retention, WIP, revenue recognition, margin from the ledger | 0 | No ledger roll-up. Margin is not derived from postings, so it cannot reconcile. |
| 10-04 | Field service: checklists, signature, warranty, SLA, dispatch | ½ | `field_service_orders` exists with a route but **no navigation entry**; checklists, signature and SLA tracking are absent. |

### §11 Additional modules — 2.8 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 11-01 | POS: shifts, cash reconciliation, returns, discounts, printing, payment methods, offline policy | ½ | `pos_shifts` and printing exist; shift close/cash reconciliation and returns are not tested. |
| 11-02 | Fixed assets: impairment, revaluation, transfer, disposal, depreciation books, GL reconciliation | ½ | Depreciation runs exist; impairment, revaluation, transfer and disposal are absent, and the depreciation run is not reconciled to the ledger by test. |
| 11-03 | Manufacturing: BOM versions, work orders, consumption, labour/overhead, scrap, WIP, variance | ½ | Tables exist, route has **no navigation entry**; no consumption or variance posting. |
| 11-04 | E-commerce: catalog, stock sync, order import, payment reconciliation, shipping, returns | ½ | `ecommerce_orders` exists; sync, import and reconciliation do not. |
| 11-05 | Document management, quality inspection, fleet, subscriptions/recurring billing | 0 | `attachments`, `subscriptions`, `plans` tables **do not exist**. No quality or fleet module. |

### §12 Architecture — 3.2 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 12-01 | Modular structure, explicit service interfaces | ✓ (adapted) | Satisfied by the current structure; the specification's named technologies are ratified by decision, not adopted. See Appendix A and `N-01`. |
| 12-02 | No ledger writes outside the accounting boundary | ½ | Service layer owns posting, but **no automated check prevents** a controller writing ledger rows directly. |
| 12-03 | Pipeline: lint + migration dry run + full suite + isolation suite on every push | ½ | Pipeline runs install, a syntax lint and the suite. No migration dry run, no isolation suite gate. |
| 12-04 | Background work, idempotency, structured logs, correlation IDs, health checks, no external call inside a transaction | ½ (adapted) | Scheduled relay satisfies the transport intent. Structured logs with correlation IDs and a health endpoint are missing. |

### §13 Data model — 3.6 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 13-01 | Core entities incl. companies, branches, fiscal periods, exchange rates | ½ | `companies`, `branches`, `exchange_rates` **do not exist**; only tenants. |
| 13-02 | Inventory and sales entities incl. batches, stock balances, order lineage | ½ | `batches` missing; `serial_numbers` unwired; no per-location balance table. |
| 13-03 | Tax, e-invoicing, banking, projects, payroll, contracts | ½ | `tax_transactions`, `einvoice_submissions`, `bank_accounts`, `contracts` missing. |
| 13-04 | Approvals, outbox, attachments, subscriptions | ½ | `approval_logs` and the outbox exist; `attachments`, `subscriptions`, `plans` missing. |
| 13-05 | Tenant isolation at the data layer, optimistic concurrency for drafts | ½ (adapted) | Scoping is by query builder with fail-closed middleware and a unit isolation test; no `version` column discipline proven, no composite tenant foreign keys verified. |

### §14 API & workflow — 2.2 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 14-01 | Versioned API covering the core domains | ½ | An `/api/v1` block exists and `openapi.json` documents a handful of read endpoints. Companies, journals, tax, banking, projects, payroll and e-invoicing are not exposed. |
| 14-02 | Contract discipline: validation, pagination, filtering, sorting, structured errors, correlation ID, idempotency | 0 | Not implemented or not consistent. No stale-version 409. |
| 14-03 | Maker-checker with thresholds by amount, discount, credit overrun, stock variance | ½ | `approval_logs` is written and a submit/approve path exists; **no threshold rules**, no maker ≠ checker assertion, no approval invalidation on material edit. |
| 14-04 | Signed webhooks, retries, mapping versions, reconciliation | 0 | No webhook surface. |

### §15 Security & privacy — 3.6 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 15-01 | Role/permission matrix scoped tenant/company/branch/action | ½ | RBAC tables exist; 9 of 157 routes gated; no company/branch scope. Worse than a missing gate: the middleware's module check denies **only the cashier role**, so every other role passes (`CT-17`). |
| 15-02 | Session security, password policy, rate limits, secret handling | ½ | **MFA is real and was under-credited here**: hashed OTP, five-minute expiry, attempt counter, and `throttle:5,1` on both `/login` and `/login/mfa` (`routes/web.php:11,13`). What is genuinely missing: `/setup` has no throttle; the initial admin password rule is `min:6` with no complexity check (`AuthController::saveSetup`); `SESSION_SECURE_COOKIE` and `SESSION_ENCRYPT` are unset, so the session cookie may travel over plain HTTP; there is no idle or absolute expiry; and no test covers lockout, OTP replay or MFA bypass. See `CT-14`. |
| 15-03 | Append-only audit of login, change, approval, posting, export, privileged action | ½ | `audit_logs` exists; nothing prevents update/delete through the application, and approvals/exports are not all logged. |
| 15 (acceptance) | Independent security review, zero open critical/high | 0 | Not commissioned. `B-02` alone would fail it. |

### §16 Reporting, UX & AI — 2.6 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 16-01 | Executive dashboard: every metric defined, dated, sourced and drillable; cheque maturities, tax exceptions, rejected invoices | 0 | Dashboard shows cash, receivables, payables and low-stock only. **Gross profit, net profit, monthly sales chart, project profitability and rejected-invoice alerts are absent**, and two figures are hard-coded (see `CT-04`). |
| 16-02 | Bilingual, RTL/LTR, keyboard navigation, global search, saved filters, configurable columns, accessible forms | ½ | A client-side toggle exists but translates only leaf links in the header, nav and sidebar. Page bodies, tables, forms, validation messages and printed documents stay Arabic; `dir` is hard-coded RTL in the layout. |
| 16-03 | AI assistants read-only, cited, forecasts labelled | ½ | Assistant screen exists; no evidence that its tools are read-only or that answers cite records. |
| 16-04 | AI controls: no unrestricted SQL, no autonomous posting/payment, injection defence, redaction, tenant isolation | 0 | No control set, no test. |

### §17 Testing & release gates — 2.2 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 17-01 | Unit coverage of financial logic | ½ | 8 unit files, 21 tests. Thin but real. |
| 17-02 | Golden cases with accountant-approved numbers | ½ | 5 of 12 (GC-01, 02, 03, 04, 11). |
| 17-03 | Integration tests for external submission | 0 | No accepted/rejected/timeout/duplicate simulation. |
| 17-04 | Non-functional: isolation, permissions, p95 < 2 s, backup/restore drill, accessibility | 0 | Only the unit isolation test exists. |
| 17-05 | Release gate automation, evidence bundle per release | 0 | No gate job, no evidence bundle, no sign-off sheet. |

### §18 Roadmap & staffing — 3.0 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 18 | Phased plan with dependencies, effort, gates | ✓ (document) | `docs/PRD-002-spec-conformance.md` §8 defines phases and gates. It is not yet reflected in the traceability register, and no phase has been formally closed. |

### §19 Commercial, migration, handover — 2.4 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 19-01 | Commercial model: plans, subscriptions, billing | 0 | `plans`, `subscriptions` tables **do not exist**. |
| 19-02 | Migration manual and cutover/rollback rehearsal with control totals | 0 | No migration manual, no rehearsal record. |
| 19-03 | Data retention and archive rules | 0 | Nothing. Relevant to `P-6`. |
| 19-04 | BRD, SRS, accounting manual, tax manual, permissions matrix, ERD, data dictionary | ½ | Only the PRD exists. |
| 19-05 | Support severity levels and response targets | 0 | Nothing. |

### §20 References & open decisions — 2.4 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 20-01…20-03 | Source register, glossary, assumptions | 0 | Nothing in the repository. |
| 20-04 | Dated legal requirements matrix signed by a Jordanian specialist | 0 | Not commissioned. Blocks §03 and §09 acceptance. |
| 20-05 | Open decisions register with owner and date | ½ | A decision record directory exists; no live register with dates. |

---

## 6. Cross-cutting defects

Each of these is one root cause producing many visible failures. Fix them before the module work, or every module fix will be re-done.

### CT-01 · The application runs on UTC, not Jordan time `[01-04]`

**Evidence:** `config/app.php:68` → `'timezone' => 'UTC'`. The layout header prints `date('Y-m-d')` from that clock. Every stored timestamp, every "today" default on a document date, and every report boundary is therefore computed seven hours away from the user (UTC+3 in summer, UTC+2 in winter — Jordan reinstated DST, so the offset is not constant).

**Consequence:** an invoice posted at 01:30 on the 1st of the month in Amman is dated and reported in the previous month. A period close run at the boundary can reject a legitimate document or accept one that belongs to the closed period. This is a **correctness** defect, not a cosmetic one.

**Build:**
1. Set the application timezone to `Asia/Amman` in `config/app.php`.
2. Store timestamps in a single consistent zone; convert only at the display boundary. Do not store local-time strings without a zone.
3. Make every "today" default, report range and period boundary use the configured zone, not the server clock.
4. Add a test that freezes the clock at 23:30 UTC and asserts a document dated 02:30 Amman lands on the Amman date and in the Amman month.

**Acceptance:** the header date equals the Amman date at any hour. A month-boundary posting test passes in both DST states.

**Test:** `operating_timezone_is_amman`, `month_boundary_posting_uses_amman_date`.

---

### CT-02 · Money is displayed at two decimals in 126 places and three in 83 `[01-04, 02-06]`

**Evidence:** 126 occurrences of `number_format(…, 2)` and 83 of `number_format(…, 3)` across the application and views. The dashboard alone formats four money figures at 2 dp (`resources/views/erp/dashboard.blade.php`). The money value object's own header states that JOD has three decimals.

**Consequence:** the same balance can appear as 1,160.00 on one screen and 1,160.000 on the ledger. Fil-level rounding differences accumulate and break the reconciliation between a report and the ledger. It also violates the specification's explicit three-decimal requirement for JOD.

**Build:**
1. Introduce **one** formatting entry point that takes an amount, a currency and a context, and returns the correct scale. Nothing else may call the raw formatter for money.
2. Replace every money call site. Percentages, quantities and ratios legitimately use 2 dp — classify each of the 126 sites as money or not; do not blanket-replace.
3. Add a static check in the pipeline that fails when a raw formatter is used with a currency variable.
4. Write the rounding policy into the accounting manual (`N-05`).

**Acceptance:** no money value is rendered at the wrong scale anywhere in the interface or in a printed document; a grep for the raw formatter against money variables returns zero.

**Test:** `money_renders_three_decimals_for_jod`, `formatter_rejects_mixed_scale`.

---

### CT-03 · The brand palette is hard-coded instead of tenant-driven `[16-02]`

**Evidence:** `#1F2E4A` appears 832 times across 74 views. The layout builds a theme object where both `ssc.green` and `ssc.gold` default to `#1F2E4A`, so the "accent" colour can never differ from the primary. Tenant fields `primary_color` and `accent_color` exist and are read, but most views ignore them.

**Consequence:** the platform cannot be white-labelled, and a tenant who sets a light primary colour gets unreadable contrast on the dark header. The visual guide's theming requirement is not met.

**Build:** define one semantic palette (primary, accent, surface, text, danger, success, warning) resolved once per request from tenant settings with contrast-checked defaults, expose it to views, and replace literal hex values with the semantic tokens screen by screen. Enforce a minimum contrast ratio on tenant-supplied colours.

**Acceptance:** changing a tenant's primary colour changes every screen, including printed headers, with no literal hex left in module views.

**Test:** `tenant_theme_applies_across_views`, `low_contrast_tenant_colour_is_rejected`.

---

### CT-04 · The dashboard displays fabricated figures `[16-01, 17-05]`

**Evidence:** `resources/views/erp/dashboard.blade.php` contains a literal `12,500.00` for total expenses, and the bar widths are hard-coded at `78%`, `35%` and `52%` regardless of the data. The "purchases" bar is fed the same `$totalPayables` value shown in the payables card, so one number is presented as two different metrics.

**Consequence:** this is the single most damaging finding in the report for credibility. A dashboard that displays an invented expense figure and fixed bar widths will be caught in the first minute of a demo by anyone who checks one number against a report. It is also why §16-01 scores zero.

**Build:** remove every literal figure. Compute each metric from the ledger with an explicit definition, date range and source, expose the definition in the interface (tooltip or footnote), and link each card to the underlying transactions. If a metric cannot be computed yet, show "not configured" rather than a number.

**Acceptance:** zero literal money values and zero literal percentages in the dashboard template. Every displayed figure is reproducible from a report for the same date range.

**Test:** `dashboard_metrics_match_ledger_totals` (build fixtures, compare dashboard output to journal aggregates), `dashboard_template_has_no_literal_amounts`.

---

### CT-05 · Bilingual support is a label-swapper, not a language mode `[16-02, 01-04]`

**Evidence:** `resources/views/layouts/app.blade.php` hard-codes `<html lang="ar" dir="rtl">`. `config/app.php:81` reads `APP_LOCALE` with a default of `en`, and nothing uses it. A client-side dictionary translates roughly forty navigation labels — and only leaf anchors in the header, nav and sidebar. Page bodies, tables, form labels, validation messages, flash messages, printed invoices and PDF exports remain Arabic in English mode.

**Consequence:** switching to English produces an Arabic page with English menu items. Printed documents cannot be issued in English, which Jordanian export-facing businesses require.

**Build:**
1. Resolve locale per request from user preference, then tenant default, then application default.
2. Set `lang` and `dir` from the resolved locale on the server, not by a client-side attribute flip.
3. Move all user-facing strings to translation resources; remove the client dictionary once the server side is complete.
4. Make print templates and PDF exports locale-aware, including mirrored margins and LTR tables.
5. Add a test that renders the dashboard, an invoice editor and a printed invoice in both locales and asserts no Arabic text remains in the English render.

**Acceptance:** English mode has no Arabic body text; RTL and LTR layouts are both correct; print output follows the selected locale.

**Test:** `english_render_has_no_arabic`, `print_template_follows_locale`.

---

### CT-06 · Seven screens are built but linked from nowhere `[05-01, 10-04, 11-03, 16-02]`

**Evidence:** comparing every `->name(` in `routes/web.php` against every `route('…')` call in all 74 view files leaves these `GET` screens with no inbound link anywhere in the interface — not in the master navigation, not from any page:

| Route name | Route | Controller |
|---|---|---|
| `erp.crm.index` | `GET /crm` | `CrmController::index` |
| `erp.field_service` | `GET /field-service` | `FieldServiceController::index` |
| `erp.landed_costs` | `GET /landed-costs` | `LandedCostController::index` |
| `erp.reports.cheques` | cheques report | `ReportsController` |
| `erp.reports.stock_ledger` | stock ledger report | `ReportsController` |
| `erp.products.lookup` | product lookup endpoint | `ErpController` |
| `erp.stream` | `GET /stream` (SSE) | `ErpController::stream` |

Correction to the earlier reading of this defect: **manufacturing is in the navigation** (`erp.manufacturing` is reachable), and hotels and the POS hub are too. The seven above are the complete set, and two of them are reports that a user would expect to find under Reports.

**Consequence:** delivered functionality is invisible, so it scores as missing in any audit, and any test that only hits routes directly will overstate coverage.

**Build:** add each module to the navigation with an explicit permission, a clear Arabic and English label, and active-state highlighting. Then add a navigation coverage test: every module hub route must be reachable from the rendered navigation for a user holding its permission.

**Acceptance:** zero hub routes unreachable; the coverage test enumerates the route table.

**Test:** `every_module_hub_is_reachable_from_navigation`.

---

### CT-07 · The document lifecycle has no transition map `[02-02]`

**Evidence:** `document_status` now exists and is written, but any status can be assigned to any document. There is no single allowed-transition table, no illegal-transition exception, and no test that `posted → approved` is refused.

**Consequence:** a posted document can be moved back to an approved or draft state, which destroys the meaning of "posted" and makes the audit trail a suggestion.

**Build:** one transition map per document type; a transition service that is the only writer of the column; an explicit exception type for illegal transitions; a test per document type that walks the graph and asserts every illegal edge throws.

**Acceptance:** `posted` is terminal except for `reversed`; no code path assigns the column outside the transition service.

**Test:** `lifecycle_transition_matrix` (parameterised over all document types).

---

### CT-08 · Posted documents are not immutable at the data layer `[02-02, 13-05]`

**Evidence:** no guard prevents an update to a posted invoice, voucher, journal entry or expense. Immutability exists only by convention in the services.

**Consequence:** a plausible future change silently rewrites history; reconciliation breaks with no error.

**Build:** enforce immutability where the platform permits (guarded model plus a data-level constraint or trigger-equivalent), and add a test that an update attempt on a posted row fails loudly. Corrections must go through a linked reversal that nets to zero.

**Acceptance:** the update attempt throws; GC-05 passes.

**Test:** `posted_document_update_is_refused`, `reversal_nets_to_zero`.

---

### CT-09 · A submission timeout is retried without reconciliation `[04-04]`

**Evidence:** `app/Console/Commands/ProcessJoFotaraOutbox.php` moves a timed-out submission to `retry_scheduled` and the relay resends it. There is no `uncertain` state and no reconciliation query before resend.

**Consequence:** the clause explicitly forbids assuming the government side is idempotent. A timeout means the submission **may already have been accepted**; resending can create a duplicate fiscal document, which is a legal problem, not a technical one.

**Build:** add `uncertain` to the state machine. A timed-out submission enters `uncertain`, is quarantined from the retry path, and is resolved by a reconciliation job that queries the official status by identifier before any resend. Only a confirmed non-receipt may return to `retry_scheduled`. Record the resolution and its evidence on the submission.

**Acceptance:** a simulated timeout never produces a second submission; the state is visible and resolvable by an operator.

**Test:** `timeout_enters_uncertain_and_never_resends_unreconciled` (part of GC-10).

---

### CT-10 · The audit log is mutable `[15-03]`

**Evidence:** `audit_logs` is a normal table; the application has no guard preventing update or delete, and no test asserts append-only behaviour. Approvals, exports and privileged actions are not all logged.

**Build:** remove every update/delete path in code, add a guard at the data layer, log login, data change, approval, posting, reversal, export and privileged actions with actor, tenant, correlation ID and before/after values.

**Acceptance:** an update or delete attempt on an audit row fails; the required action list is covered by tests.

**Test:** `audit_log_is_append_only`, `privileged_actions_are_audited`.

---

### CT-11 · No correlation IDs, structured logs or health endpoint `[12-04]`

**Evidence:** nothing in the application emits a correlation ID, and failures surface only as a user-visible error page. Two health surfaces already exist, and both are corrections to the earlier reading of this defect: the framework liveness route `/up` is registered (`bootstrap/app.php:13`), and `ApiV1Controller::health` returns a static `{"status":"ok","service":…,"timestamp":…}`. Neither answers "is the system healthy" — a dead relay or a growing outbox backlog returns `ok` — so the gap is the four readiness signals, not the existence of an endpoint.

**Build:** assign a correlation ID per request, propagate it to every log line and to outbox records, emit structured log lines for posting, approval, submission and failure, and add an authenticated health endpoint reporting database connectivity, pending outbox depth, oldest pending age and last successful relay run.

**Acceptance:** one request can be traced end to end from its log lines; the health endpoint reports the four signals.

**Test:** `correlation_id_propagates_to_logs_and_outbox`, `health_reports_backlog_age`.

---

### CT-12 · No optimistic concurrency on drafts `[13-05, 14-02]`

**Evidence:** no `version` column discipline; two users editing one draft silently overwrite each other.

**Build:** add a version column to editable documents, increment on write, reject a stale write with a 409 and a message that names the conflict, and surface it in the editor.

**Acceptance:** a stale save is refused and nothing is overwritten.

**Test:** `stale_draft_write_returns_conflict`.

---

### CT-13 · 148 routes have no declared permission `[15-01]`

**Evidence:** 157 route declarations, 9 with `EnforcePermission`, 0 with a gate. Controller-level role checks are inconsistent and incomplete.

**Build:** classify every route into a permission name or a documented public allowlist, attach the gate per group, and add a test that enumerates the route table and fails on any unclassified route.

**Acceptance:** the enumeration test is green and the allowlist has fewer than ten entries.

**Test:** `every_route_has_a_declared_permission`.

---

### CT-14 · The session cookie can travel over plain HTTP, and the first password rule is six characters `[15-02]`

**Evidence:** `config/session.php:172` sets `'secure' => env('SESSION_SECURE_COOKIE')`, which is **unset in `.env.example`** and therefore `null` — the cookie is sent over HTTP as readily as HTTPS. `'encrypt' => env('SESSION_ENCRYPT', false)` (`:50`) leaves session payloads unencrypted at rest in the database session table. Nothing calls `URL::forceScheme('https')`, so generated URLs follow the request scheme. Separately, `AuthController::saveSetup` validates the first administrator password as `required|string|min:6|confirmed` — no length floor worth the name, no complexity, no check against the username or e-mail. Rate limiting on auth exists only on `/login` and `/login/mfa`; `/setup` has none, and `/setup` is the route that creates the first privileged account.

**Consequence:** on any deployment that is not behind a TLS-terminating proxy that rewrites `X-Forwarded-Proto`, a session cookie is capturable on the wire, and the account that can do everything is protected by a six-character password. This is the single cheapest finding in the report to exploit and the cheapest to close.

**Build:** set `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true` and `SESSION_SAME_SITE=lax` in the production environment template; force the HTTPS scheme when the application is not on a loopback host; raise the setup password rule to a documented policy (minimum twelve characters, reject the username, e-mail local-part and a small common-password list) and reuse the same rule everywhere a password is set; add `throttle` to `/setup` and to the password-change route; add the idle and absolute session expiry that `15-02` requires.

**Acceptance:** a request over plain HTTP is redirected to HTTPS with `Strict-Transport-Security` set; the session cookie carries `Secure`, `HttpOnly` and `SameSite`; a password shorter than the policy is refused with a validation message in both languages; the sixth wrong OTP attempt is refused.

**Test:** `session_cookie_is_secure_and_httponly`, `password_policy_rejects_weak_input`, `setup_route_is_rate_limited`, `mfa_attempt_limit_enforced`.

---

### CT-15 · Reference columns have no foreign keys, and no composite tenant key exists `[13-05]`

**Evidence:** 83 `unsignedBigInteger` columns across the migrations; 44 are `foreignId` and 43 of those call `constrained()`, which leaves roughly **39 integer reference columns with no referential constraint at all**. Not one composite `(tenant_id, id)` foreign key exists — the array form is used zero times. The migrations declare 131 indexes, so reads are indexed while integrity is not enforced.

**Consequence:** deletes orphan child rows silently, and `13-05`'s "tenant isolation at the data layer" rests entirely on every query remembering its `where tenant_id`. One forgotten clause in 125 methods of one controller is all it takes. A composite key makes cross-tenant linkage *impossible* rather than *unlikely*.

**Build:** enumerate every reference column and classify it (tenant, user, document, lookup); add the missing FKs with explicit delete behaviour; add composite tenant FKs on every tenant-owned child table; add a schema test that fails when a `_id` column has neither an FK nor a documented exception.

**Acceptance:** the schema test is green with an exception list under ten entries, and a delete of a parent row either fails or cascades by design.

**Test:** `every_reference_column_has_a_foreign_key`, `cross_tenant_child_row_is_rejected_by_the_database`.

---

### CT-16 · The schema cannot store the third decimal in 65 money columns `[02-06]`

**Evidence:** money is `decimal(15,2)` in 65 columns and `decimal(15,3)` in 52, with ten more columns at six other precisions — `decimal(5,2)`, `decimal(12,3)`, `decimal(19,3)`, `decimal(6,3)`, `decimal(8,4)`, `decimal(10,4)`, `decimal(12,4)`, `decimal(19,4)` and `decimal(12,6)`. The display inconsistency in `CT-02` (126 places at two decimals, 83 at three) is a symptom of this: half the columns are physically incapable of holding a third decimal.

**Consequence:** a JOD 0.001 unit cost or a 3-decimal tax fraction is **truncated at write time**, not at display time. Reconciling a 3-decimal report to a 2-decimal column cannot succeed, and no formatter change can repair it. This is the defect that makes "money precision" look like a cosmetic item when it is a schema item.

**Build:** one type for amounts (`decimal(15,3)`) and one for rates (`decimal(15,6)`); a widening migration with a documented backfill for the 65 columns; the single formatter from `CT-02` applied at the same time so the display and the storage agree; regenerate the golden-case numbers at three decimals.

**Acceptance:** a golden case with a 0.001 unit price round-trips through save, post and report without loss.

**Test:** `money_columns_are_three_decimal`, `golden_case_third_decimal_round_trips`.

---

### CT-17 · Module access denies nobody except cashiers `[15-01]`

**Evidence:** `app/Http/Middleware/WatheeqAuthMiddleware.php` maps URL prefixes to module keys, then evaluates: `if (!in_array($moduleKey, $userModules) && !in_array($moduleKey, ['definitions','invoicing'])) { if ($currentUser->role === 'cashier' && in_array($moduleKey, [...])) { return redirect(...); } }`. The outer condition detects a violation; the inner condition only acts when the user is a cashier. For every other role the body is empty, so the request proceeds. A user whose `enabled_modules` excludes `hr` still reaches `/hr`.

**Consequence:** this is worse than a missing gate, because it looks like one. `B-05` and `W-06` would otherwise attach permission middleware on top of a bypass that already returns `200`. Any demo of "role-based access" using a non-cashier account passes without proving anything.

**Build:** deny by default — remove the cashier special case so the violation always redirects with 403; drive the decision from the permission matrix rather than URL-prefix strings; keep one documented allowlist; parameterise a test over every role × every module.

**Acceptance:** for a user lacking a module permission, the module's `GET` route answers 403, for every role including `admin` where the matrix says so.

**Test:** `module_access_matrix_denies_by_default` (parameterised over roles × modules).

---

### CT-18 · Raw exception messages are printed into the user interface `[14-02, 15-02]`

**Evidence:** `ErpController` wraps every write in `catch (\Throwable $e)` and returns `back()->withErrors(['error' => 'خطأ أثناء ترحيل الفاتورة: ' . $e->getMessage()])` (lines 75-79, 92-96, and the same pattern in each of the nine write methods). `bootstrap/app.php`'s `withExceptions` block is empty, and **13 of the 14 controllers contain no `catch` block at all** — 22 `catch` sites exist in the application, every one of them in `ErpController`, 8 of which print `\Throwable`.

**Consequence:** a duplicate key, a missing column or a driver error prints the statement, table and column names to the user — schema disclosure — and on some paths a file and line. It also destroys the distinction between "the accountant made a mistake" and "the system is broken", which is exactly the signal an operations team needs during month-end.

**Build:** one exception renderer in `withExceptions`: domain exceptions map to 422 or 409 with a bilingual message, everything else is logged with the correlation ID from `CT-11` and rendered as a generic bilingual error page. Delete the `\Throwable` print. Assert that no response body contains a SQL fragment or a file path.

**Acceptance:** an induced database error produces a generic message, one log line with a correlation ID, and no internals in the HTML.

**Test:** `unexpected_error_does_not_leak_internals`.

---

### CT-19 · Every list screen loads its entire table `[17-04, 16-02]`

**Evidence:** exactly **one** `paginate(` call exists in the whole application (`ErpController:2482`). The other list screens — invoices, vouchers, products, journal lines, audit log, contacts, cheques — read full result sets and render them.

**Consequence:** performance degrades linearly with the customer's success. `17-04`'s p95 < 2 s cannot be met on a table of 100k invoice lines, and the current demo dataset hides it completely. This also makes the "works on my machine" demo structurally misleading.

**Build:** paginate every list with the page size in configuration; keep filters, sort and search in the query string so a page is linkable; add a composite index per filtered column; measure with a generated 100k-row dataset before claiming the budget.

**Acceptance:** every list route renders at most one page of rows and preserves its filters across pages.

**Test:** `list_screens_are_paginated` (enumerates list routes), plus the load assertion in `W-60`.

---

### CT-20 · There is no production environment template and no scheduler documentation `[12-04, 19-02]`

**Evidence:** `.env.example` is the framework's stock file: the application name is still the default, `APP_DEBUG=true`, the connection is the default file database, `MAIL_MAILER=log`, `FILESYSTEM_DISK=local`, `SESSION_ENCRYPT=false`, and `SESSION_SECURE_COOKIE` is not set. Nothing in the repository documents the `schedule:run` cron entry that the JoFotara outbox depends on, or a queue worker.

**Consequence:** in any environment not hand-configured by the person who wrote the code, the outbox simply never runs — invoices are silently never submitted — and the first production install boots in debug mode against a file database. This belongs to `CT-11`'s health signal and `W-64`'s runbook, but it is a defect in the repository today.

**Build:** a production environment template with debug off, secure cookies on, explicit database and storage paths; a runbook naming the two cron entries and the worker; a readiness signal that fails when the relay has not completed a run within two intervals.

**Acceptance:** a clean install following only the runbook has debug off, secure cookies, and a relay that runs unattended.

**Test:** `production_config_disables_debug_and_forces_secure_cookies`, `relay_readiness_fails_without_a_recent_run`.

---

**On this block of items.** `CT-15` through `CT-21` were added after the first version of this report, when it was checked against the file inventory rather than against the specification alone. They share a shape: each is invisible to a unit test, invisible in a demo, and found only by counting something across the whole tree. That is precisely the class of defect that produced the original 59%, so they are listed as defects rather than as observations.

---

### CT-21 · One controller holds two thirds of the request surface `[12-01]`

**Evidence:** `app/Http/Controllers/ErpController.php` is 2,834 lines with **125 of the 188 public methods** in the application; the other 13 controllers hold 63 between them. Every module change lands in that one file.

**Consequence:** `§12-01` claims a modular structure, but module boundaries exist only as directories. Every work order in Phases 1-4 will edit the same file, which means merge collisions for any team larger than one, and a 2,834-line class that nobody can review honestly. It also concentrates the `CT-17` bypass risk: 125 methods, one middleware.

**Build:** split by module behind the existing route names — invoices, inventory, HR, POS, hotels, definitions, banking — one controller per module, no behaviour change, one commit per extraction so the suite proves each step. Do it before Phase 1, otherwise the split has to happen after the behaviour changes and both become unverifiable.

**Acceptance:** no controller exceeds 600 lines; every route name and URL is unchanged; the suite is green after each extraction with no test edited.

**Test:** no new behaviour test — the existing suite must stay green; add a size ceiling to the boundary check in `W-63`.

---

## 7. Work orders

Effort is developer-days for an engineer already familiar with the codebase. The test is written in the same commit as the behaviour.

### Phase 0 — Stabilise and make the evidence real (≈ 20 d)

#### W-01 · Commit the current fixes and make the pipeline report the truth · `B-01` · 0.5 d

Delete `public/live_audit.php`, commit the middleware, lifecycle service, schedule and migration, confirm the pipeline executes 21 tests. Acceptance: a fresh clone passes with no local files.

#### W-02 · Operating timezone · `CT-01`, `01-04` · 0.5 d

Configure `Asia/Amman`, route every "today" and report boundary through it, and add the month-boundary test.

#### W-03 · Money precision · `CT-02`, `02-06` · 3 d

One formatter, 126 call sites classified, a pipeline check against mixed scale, rounding policy documented. Acceptance: JOD always renders three decimals in interface, print and export.

#### W-04 · Real-schema verification · `B-03`, `12-03` · 2 d

A test that migrates an empty database and asserts the lifecycle column, type, default and index; a migration dry run added to the pipeline; the unit test's fabricated schema trimmed so it can no longer mask a broken migration.

#### W-05 · Feature test harness · `B-04`, `17-01` · 5 d

The feature layer, an in-memory database, fixture factories for tenant, user, account, product, contact and invoice, and the ability to build the whole schema from migrations inside a test.

#### W-06 · Permission matrix on every route · `B-05`, `CT-13`, `15-01` · 6 d

Permission names per module and action, gate attached per group, public allowlist, the route-enumeration test, and the permissions screen turned from a stub into a working matrix editor.

#### W-07 · Traceability register · `01-02`, `17-05` · 3 d

One hundred rows: clause, requirement, status, test name, evidence link, owner. This becomes the only number anyone is allowed to quote. Template in §12.

### Phase 1 — Financial core and evidence (≈ 52 d)

#### W-08 · Lifecycle state machine · `CT-07`, `02-02` · 3 d

Transition map per document type, single writer, illegal-transition exception, parameterised matrix test. `posted` terminal except `reversed`.

#### W-09 · Posted immutability · `CT-08`, `02-02` · 2 d

Data-level guard plus refusal test, reversal path that nets to zero (GC-05).

#### W-10 · Approval thresholds and maker-checker · `14-03` · 4 d

Threshold rules by amount, discount percentage, credit overrun and stock variance; maker ≠ checker enforced; approval invalidated when a material field changes, returning the document to draft; approval evidence in the audit log.

*Test:* `approval_threshold_triggers`, `maker_cannot_approve_own_document`, `material_edit_invalidates_approval`.

#### W-11 · Fiscal periods: close, reopen, guard · `02-04` · 4 d

Wire the existing `fiscal_periods` table — it currently has zero code references. Close and reopen with a mandatory reason and an audit row. The period guard must read periods, not just fiscal years, so a sub-period lock is enforceable.

*Test:* `posting_into_closed_period_is_refused` (extends GC-04), `reopen_requires_reason`.

#### W-12 · Year-end closing · `02-04` · 5 d

Retained earnings carry-forward, opening balances for the new year, controlled reopening, comparative periods. *Test:* `year_end_carries_profit_to_retained_earnings`, `comparative_period_ties_to_closed_year`.

#### W-13 · Recurring, accrual and prepayment templates · `02-04` · 4 d

Scheduled templates that are resumable and idempotent (`P-2`): a run missed by the scheduler must catch up exactly once. *Test:* `recurring_template_runs_once_per_period`, `missed_schedule_catches_up_without_duplicate`.

#### W-14 · Subledger depth · `02-03` · 5 d

Allocation against specific invoices, partial payments, advances, installments, write-off with approval. *Test:* `partial_payment_allocates_to_named_invoice`, `write_off_requires_approval` (GC-06).

#### W-15 · Aging and credit control · `02-03`, `05-03` · 3 d

Buckets current / 30 / 60 / 90 / 90+, computed from due dates and cleared amounts; credit limit hard and soft blocks applied at order and invoice; overdue block; payment-term enforcement. *Test:* `aging_buckets_are_exact`, `credit_limit_blocks_invoice`.

#### W-16 · Report set with export and drill-down · `02-05` · 6 d

General ledger, subsidiary ledger, trial balance, income statement, statement of financial position, cash-flow statement, budget comparison, cost-centre report, project profitability. Each: date range, comparison period, export, and drill-down to the posting that produced the figure. *Test:* one per report asserting totals equal the journal aggregate for the same range.

#### W-17 · Tax rule snapshot per document · `03-05`, `03-02` · 3 d

Persist the rule version, rate and base used on every issued line, so a historical invoice can be re-explained after a rate change. *Test:* `historical_invoice_explains_itself_after_rate_change`.

#### W-18 · Tax categories · `03-01` · 2 d

Zero-rated, exempt and out-of-scope as distinct categories, with different posting accounts and different declaration lines. *Test:* `zero_rated_and_exempt_post_differently`.

#### W-19 · Input tax recoverability · `03-03` · 2 d

Recoverable flag, non-recoverable allocation to expense or asset cost, import and customs evidence attachment. *Test:* `non_recoverable_input_tax_capitalises_into_cost`.

#### W-20 · Tax registers, draft returns, withholding · `03-04` · 3 d

Period-configurable registers, a draft return generated from postings, withholding, deductible and non-deductible expense reports, and an export bundle an accountant can file from. *Test:* `draft_return_ties_to_tax_transactions`.

#### W-21 · Reconciliation assertions · `02 acceptance`, `07 acceptance` · 2 d

AR subledger equals the GL control account; inventory value equals the GL inventory account; after every scenario, not only the golden path. *Test:* `ar_control_ties_after_every_scenario`.

#### W-22 · HTTP-level tenant isolation suite · `15 acceptance`, `P-5` · 3 d

Two tenants, every list, detail, report and export route, asserting 403 or an empty result — never another tenant's row. This is the executable form of the row-security adaptation. *Test:* `tenant_b_cannot_reach_tenant_a` (parameterised over the route table).

### Phase 2 — Compliance and supply chain (≈ 46 d)

#### W-23 · `uncertain` state and reconciliation before resend · `CT-09`, `04-04` · 4 d

Add the state, quarantine timed-out submissions, resolve by status query before any resend, resolve only to `retry_scheduled` on confirmed non-receipt, record the resolution evidence. *Test:* `timeout_enters_uncertain_and_never_resends_unreconciled` (GC-10).

#### W-24 · Duplicate-submission key · `04-04` · 2 d

One unique submission key per invoice version; a replayed request must not create a second submission. *Test:* `replay_creates_no_second_submission`.

#### W-25 · Immutable submission archive · `04-03` · 3 d

Payload, hash, response, timestamps, attempt count, official identifier and QR stored separately from the outbox work queue, never mutated after the terminal state. *Test:* `archive_is_immutable_after_terminal_state`.

#### W-26 · Schema validation and versioned mapper · `04-02` · 2 d

Validate against the current official schema before submission; fail to an operator queue, not to a retry; version the mapper so a schema change is a configuration change, not a rewrite. *Test:* `invalid_payload_never_reaches_submission`.

#### W-27 · E-invoice reconciliation view and alerts · `04-05` · 4 d

Issued versus submitted, unsent ageing, rejected and uncertain queues, approved returns. Rejected invoices must raise a visible alert on the dashboard and a count on the health endpoint. *Test:* `rejected_invoice_raises_alert`, `unsent_age_is_reported`.

#### W-28 · Three-way matching with tolerances · `06-02` · 4 d

Order, receipt and invoice matched with configurable quantity and price tolerances; exceptions routed to approval; a matched invoice cannot post twice. *Test:* `tolerance_exceeded_requires_approval`, `matched_invoice_posts_once`.

#### W-29 · Requisition, RFQ and supplier comparison · `06-01` · 5 d

Three tables (`purchase_requisitions`, `rfqs`, `supplier_quotes`) plus the chain to an approved order, with quoted-versus-ordered comparison. *Test:* `requisition_to_order_chain_is_traceable`.

#### W-30 · Duplicate supplier invoice and returns · `06-02`, `06-04` · 3 d

Detect supplier + reference duplicates before posting; supplier returns and debit notes that reverse the correct cost and tax lines. *Test:* `duplicate_supplier_reference_is_refused`, `supplier_return_reverses_cost_and_tax`.

#### W-31 · Landed cost allocation and late adjustment · `06-03` · 3 d

Allocation by value, quantity or weight; freight, insurance, duty, brokerage and non-recoverable tax; late cost adjustments that revalue stock and post the difference. Also add the module to navigation (`CT-06`). *Test:* `landed_cost_allocates_by_weight`, `late_cost_adjustment_revalues_stock`.

#### W-32 · Serial and batch tracking · `07-01` · 5 d

Wire `serial_numbers` (currently zero code references) and add `batches` with expiry and warranty; prevent duplicate assignment; block the sale of an expired batch. *Test:* `serial_cannot_be_assigned_twice`, `expired_batch_cannot_be_sold`.

#### W-33 · Concurrency proof for reservations · `07-05` · 3 d

Atomic availability update inside one transaction with a row-level guard; two simultaneous requests for one unit, exactly one succeeds, stock never negative. *Test:* `concurrent_reservation_has_exactly_one_winner` (GC-12).

#### W-34 · Negative stock, variance approval, stock aging · `07-03`, `07-04` · 3 d

Negative stock blocked by default with a reviewed exception; blind counts with variance approval; aging, slow-moving and reorder reports; bin locations. *Test:* `negative_stock_is_blocked`, `count_variance_requires_approval`.

#### W-35 · Inventory reconciled to the ledger on a schedule · `07 acceptance` · 2 d

Quantity **and** value, computed from movements and compared to the GL, with a report and an alert on drift. *Test:* `inventory_value_ties_to_gl` (GC-09).

### Phase 3 — Revenue, treasury and contracts (≈ 48 d)

#### W-36 · Quote-to-cash lineage · `05-02` · 7 d

Quote → order → delivery → invoice → payment → return, with versioning, validity and approval; every invoice carries its order lineage and the chain is queryable in both directions. *Test:* `invoice_traces_to_its_order` (parameterised over the chain).

#### W-37 · Commercial controls · `05-03` · 4 d

Minimum-margin approval, discount thresholds, credit check at order **and** invoice, salesperson versus accounting permission separation. *Test:* `margin_floor_requires_approval`, `salesperson_cannot_post`.

#### W-38 · CRM depth and navigation · `05-01` · 4 d

Pipeline stages, activities, follow-ups, forecast, segmentation, consent-aware marketing; add the module to navigation. *Test:* `crm_pipeline_moves_through_stages`.

#### W-39 · Commissions and recurring contracts · `05-02` · 2 d

Commission calculation from collected revenue, not invoiced revenue; recurring contract billing through the resumable scheduler. *Test:* `commission_uses_collected_amount`.

#### W-40 · Bank accounts, statement import, reconciliation · `08-01` · 5 d

`bank_accounts` table (currently missing), statement import with duplicate-line detection, matching against postings, an auditable reconciliation that cannot be completed with an unexplained difference. *Test:* `import_is_idempotent`, `reconciliation_requires_zero_difference`.

#### W-41 · Cheque depth · `08-02` · 3 d

Endorsement, custody history per holder, maturity alerts surfaced on the dashboard, and an accountant-approved posting rule per transition. *Test:* `cheque_bounce_reverses_collection` (GC-07), `cheque_custody_history_is_complete`.

#### W-42 · Collections · `08-03` · 3 d

Promised-payment dates, collection assignment, overdue reminders, disputed balances, installments. *Test:* `promise_to_pay_is_tracked_and_reminded`.

#### W-43 · Cash-flow forecast · `08-04` · 3 d

Expected receipts, supplier payments, payroll, taxes and commitments, with uncleared cheques held separately from actual cash. *Test:* `forecast_excludes_uncleared_cheques`.

#### W-44 · API surface and contract discipline · `14-01`, `14-02` · 10 d

Versioned endpoints for companies, customers, suppliers, products, accounts, journals, reports, tax, sales, purchases, inventory, banking, projects, payroll, e-invoicing, analytics and audit. Validation, pagination, filtering, sorting, structured errors, correlation ID, tenant scoping, scoped credentials. *Test:* `api_contract_suite` — unauthorised access, tenant isolation, stale version, duplicate request.

#### W-45 · Action endpoints and idempotency · `14-02` · 2 d

Submit / approve / post / reverse / cancel as explicit actions that share the lifecycle service from `W-08`; idempotency key on every mutating call. *Test:* `action_endpoint_replays_safely`.

#### W-46 · Signed webhooks · `14-04` · 2 d

Signing, retry with backoff, mapping versions, delivery log and a reconciliation view. *Test:* `unsigned_webhook_is_rejected`, `webhook_retries_then_dead_letters`.

### Phase 4 — Modules that exist but do not behave (≈ 56 d)

#### W-47 · Payroll rules wiring and lifecycle · `09-02`, `09-03` · 8 d

`payroll_rules` has zero code references; statutory payroll is therefore not driven by the rules table. Read contribution bases, caps, exemptions, employer and employee shares and income-tax bands from it, with effective dates. Then the lifecycle: draft → validate → approve → payslip → payment export → posting, with duplicate-run prevention and blocked unauthorised salary changes.

*Test:* `payroll_reads_rules_table` (GC-08), `payroll_run_cannot_be_duplicated`.

#### W-48 · Contracts and attendance depth · `09-01`, `09-04` · 4 d

Add `contracts` (currently only a UI tab), with start/end, salary basis, renewal alerts and document attachment. Attendance: duplicate punches, shift definition, holidays, missing punches, approved corrections, and restricted access to employee data.

*Test:* `contract_expiry_raises_alert`, `duplicate_punch_is_rejected`.

#### W-49 · Project accounting from the ledger · `10-02`, `10-03` · 9 d

`project_costs` has zero code references. Roll up actual cost from ledger postings, track committed cost from open orders, compare to budget, compute margin from postings only, and add timesheets, material requests, subcontractors, change orders and handover documents. Progress billing, retention, advances, work in progress and revenue recognition per the approved policy.

*Test:* `project_margin_is_derived_from_postings` (GC-style), `progress_billing_respects_retention`.

#### W-50 · BOQ versioning and field service · `10-01`, `10-04` · 3 d

BOQ version history, supplier quotations per line, bid deadlines, tender guarantees, approval; field service checklists, customer signature, warranty, SLA tracking and dispatch. Add both modules to navigation (`CT-06`).

*Test:* `boq_version_is_immutable_after_award`, `field_service_sla_breach_is_flagged`.

#### W-51 · POS shift reconciliation and returns · `11-01` · 4 d

Cashier shift open/close with expected versus counted cash, variance requiring approval, returns against the original receipt, discount authorisation, payment-method split, and an offline policy that states what happens to an unsynced sale.

*Test:* `shift_close_variance_requires_approval`, `pos_return_refuses_unknown_receipt`.

#### W-52 · Fixed-asset lifecycle · `11-02` · 4 d

Impairment, revaluation, transfer between cost centres, disposal with gain/loss, multiple depreciation books, and reconciliation of accumulated depreciation to the ledger.

*Test:* `disposal_posts_gain_or_loss`, `accumulated_depreciation_ties_to_gl`.

#### W-53 · Manufacturing consumption and variance · `11-03` · 5 d

BOM versions, work orders, material consumption, labour and overhead absorption, scrap, work in progress, finished-goods receipt and production variance posting. Add the module to navigation.

*Test:* `work_order_posts_consumption_and_variance`.

#### W-54 · E-commerce order import · `11-04` · 4 d

Catalog and stock sync, order import with duplicate prevention, payment reconciliation, shipping and returns. Every import failure is logged with the payload and a reason.

*Test:* `duplicate_web_order_is_ignored`, `failed_import_is_logged_with_reason`.

#### W-55 · Attachments, quality, fleet, subscriptions · `11-05`, `19-01` · 5 d

`attachments` with type/size quotas and retention (`P-6`), quality inspection records, fleet expenses, and `plans` + `subscriptions` + recurring billing.

*Test:* `attachment_over_quota_is_refused`, `subscription_renews_once_per_period`.

#### W-56 · Dashboard rebuilt on real metrics · `CT-04`, `16-01` · 3 d

Sales, gross profit, net profit, receivables, payables, cash, inventory value, monthly sales trend as a real chart, project profitability, cheque maturities, tax exceptions and rejected invoices. Every figure names its definition and range and drills to transactions.

*Test:* `dashboard_metrics_match_ledger_totals`, `dashboard_template_has_no_literal_amounts`.

#### W-57 · Server-side bilingual operation · `CT-05`, `16-02` · 4 d

Locale resolution per request, server-side `lang`/`dir`, translation resources for all user-facing strings, locale-aware print and export, keyboard navigation, global search, saved filters and configurable columns.

*Test:* `english_render_has_no_arabic`, `print_template_follows_locale`.

#### W-58 · AI control set · `16-03`, `16-04` · 3 d

Read-only scoped tools, citations to the underlying records, forecasts labelled as forecasts, no unrestricted query surface, no autonomous posting/payment/approval, human confirmation, prompt-injection defence, sensitive-data redaction, and a tenant-isolation test for the assistant.

*Test:* `assistant_cannot_write`, `assistant_cannot_read_other_tenant`, `assistant_cites_its_sources`.

### Phase 5 — Hardening, gates and handover (≈ 25 d)

#### W-59 · Golden cases 06–12 · `17-02` · 5 d

The seven missing cases from §9. Each is one test whose name carries its clause, with accountant-approved numbers.

#### W-60 · Non-functional suite · `17-04` · 6 d

Load to p95 < 2 s under the agreed pilot volume, backup and restore drill with a verified restore, accessibility pass, Arabic/English render check, and a vulnerability scan with zero open critical or high findings.

#### W-61 · Release gate automation · `17-05` · 3 d

A pipeline job that fails when any critical test fails or any critical/high defect is open, and produces an evidence bundle per release: test report, coverage of the 100 clauses, golden-case sheet, known-issues list, sign-off block.

#### W-62 · Observability · `CT-11`, `12-04` · 2 d

Correlation IDs, structured logs, health endpoint with database connectivity, outbox depth, oldest pending age and last successful relay run; error monitoring hook.

#### W-63 · Module boundary check · `12-02` · 1 d

A pipeline check that fails when ledger rows are written outside the accounting service layer.

#### W-64 · Documentation set · `19-04` · 6 d

BRD, SRS, accounting posting manual, Jordan tax manual, permissions matrix, workflow manual, API specification, ERD, data dictionary, test plan and evidence index, security manual, deployment runbook, support severity levels.

#### W-65 · Migration rehearsal and retention · `19-02`, `19-03` · 2 d

Chart of accounts, customers, suppliers, products, opening balances, open invoices, stock quantity and value, cheques — with duplicate detection, control totals and a written rollback.

### Phase 6 — Surfaces the specification never named (≈ 16 d)

These work orders exist because Appendix C found them, not because a clause demanded them. They are real, routed, user-facing modules with no permission, no test and no bilingual label. They are ranked last because no clause pays for them, but they are **in the system the user actually sees**, so they cannot be silently omitted from a report that claims to cover the system. If the decision is to cut them, cut them explicitly in `N-01` and delete the routes — do not leave them half-alive.

#### W-66 · Hotels and hospitality · `no clause — existing module` · 4 d

`routes/web.php:103-106`, `ErpController::hotels` / `hotelGuests`, `resources/views/erp/hotels.blade.php` and `hotels/guests.blade.php`. Room occupancy, booking, check-in/out and the guest ledger exist as screens. Missing: posting a guest invoice to the ledger, occupancy and revenue reports, and any test. The room/booking tables are not in the 84-table inventory under names this report could verify, so the first task is a schema audit of what the screens actually read.

#### W-67 · POS surface · `11-01` · 4 d

Six screens have routes and no test: `erp.pos.tables`, `erp.pos.campaigns`, `erp.pos.shifts` (open/close), `erp.pos.options`, `erp.pos.reports`, plus `erp.pos.hub` (`PosController`, 12 public methods). `W-51` covers shift cash reconciliation and returns; this order covers the other four surfaces: table occupancy linked to a ticket, campaign discount application to a sale, option/price combination validity, and a period report whose totals agree with the posted invoices.

#### W-68 · Productivity screens: notepad, phonebook, price lists, customizer · `16-02` · 3 d

`erp.notepad` (+ toggle), `erp.phonebook`, `erp.price_lists` (+ update), `erp.customizer` (+ update) are four routed screens, linked from the interface, with no permission, no bilingual labels and no test. Price lists also matter commercially: a bulk percentage change to sale and cost prices is a posting-adjacent action and must be permissioned and audited. Customizer writes tenant identity and JoFotara credentials — it is the highest-risk screen in this group.

#### W-69 · Dead and hidden surfaces · `12-01` · 3 d

| `app/Http/Controllers/SalesOrderController.php` is referenced by no route in `routes/web.php`; `app/Services/Integrations/EcommerceSyncService.php` is referenced by nothing at all — not a route, not a controller, not a command. `resources/views/erp/manufacturing.blade.php` and `erp/manufacturing/index.blade.php` both exist for one route. The biometric attendance routes are commented out at `routes/web.php:185-186` with their methods left in the controller. `erp.stream` is an SSE endpoint with no consumer. Either wire each one or delete it in a commit that says which; a half-wired module is indistinguishable from a missing one in an audit and costs maintenance in both cases.

#### W-70 · Seeders and demo data · `17-01`, `19-02` · 2 d

`DatabaseSeeder` and `UserSeeder` exist; nothing in the repository states what a clean install contains. Add a deterministic seed that produces a chart of accounts, a tax code at 16%, one customer, one supplier, one product with a valuation layer, and one posted invoice — then use it as the fixture for the feature suite in `W-05`, so tests stop fabricating schema (`B-03`).

**Total ≈ 277 developer-days** (the seven `CT-15…CT-21` items add ≈ 14 d inside `W-03`, `W-04`, `W-06`, `W-22` and `W-63`; they are not separate orders because they touch the same files), plus roughly one day of contingency per phase. Sequencing and gates are in §11.

---

## 8. Data model delta

84 tables exist. These are the ones the specification requires that **do not exist at all**, verified by searching every non-migration file and every migration for the name:

| Missing table | Clause | Why it blocks a clause | Effort |
|---|---|---|---|
| `companies` | 13-01 | Permissions must scope by company; only tenants exist | 2 d |
| `branches` | 13-01, 15-01 | Branch-level scoping and per-branch reporting are impossible | 2 d |
| `exchange_rates` | 13-01, 02-02, 03-02 | Foreign-currency postings have no dated rate source; `currencies` exists without rates | 2 d |
| `tax_transactions` | 03-05 | No per-document rule snapshot, so history cannot be re-explained | (in W-17) |
| `einvoice_submissions` | 04-03 | Submission audit must be separate from the outbox work queue | (in W-25) |
| `bank_accounts` | 08-01 | Statement import and reconciliation need an account entity | (in W-40) |
| `batches` | 07-01 | Expiry and batch-level cost are impossible without it | (in W-32) |
| `purchase_requisitions`, `rfqs`, `supplier_quotes` | 06-01 | The upstream purchasing chain has no entities | (in W-29) |
| `contracts` | 09-01 | Employment terms have nowhere to live | (in W-48) |
| `attachments` | 11-05, 19-03 | Document management and retention are impossible | (in W-55) |
| `plans`, `subscriptions` | 19-01 | The commercial model has no entities | (in W-55) |

**Tables that exist but are never read by the application** (verified: zero non-migration references): `fiscal_periods`, `payroll_rules`, `serial_numbers`, `project_costs`, `tax_declarations`, `quotations`, `sales_orders`, `purchase_orders`, `goods_receipt_notes`, `bank_transactions`, `bank_reconciliations`, `manufacturing_boms`, `manufacturing_vouchers`, `pos_shifts`, `pos_campaigns`, `roles`, `permissions`, `role_permissions`, `user_roles`, `fixed_assets`, `asset_depreciation_runs`, `price_adjustment_vouchers`, `print_templates`, `document_sequences`, `cost_centers`, `project_boq_items`, `field_service_orders`, `crm_leads`, `ecommerce_orders`, `landed_costs`, `dispatches`, `installment_vouchers`, `voucher_cheques`, `employee_terminations`, `employee_vouchers`, `salary_adjustments`.

That list is the honest state of the data model: **the schema is broad, the wiring is narrow.** Every row becomes a work order in §7. Do not report a table as delivered scope until something reads it and a test asserts the behaviour.

---

## 9. Golden cases

These are the acceptance tests. The numbers come from the specification and are not negotiable. Each is one automated test with its clause in the name. **5 of 12 exist.**

| ID | Case | Expected result | Clause | Status |
|---|---|---|---|---|
| GC-01 | Sale of JOD 1,000 + 16%, cost 600 | DR AR 1,160 · CR revenue 1,000 · CR output tax 160 · DR COGS 600 · CR inventory 600 · both sides 1,760 | 02 acceptance | ✓ |
| GC-02 | Inclusive price 116 at 16% | Base 100, tax 16 | 03 acceptance | ✓ |
| GC-03 | Unbalanced journal | Rejected, no rows written | 02-02 | ✓ |
| GC-04 | Posting into a closed period | Rejected, period named | 02-02, 02-04 | ✓ |
| GC-05 | Edit a posted entry | Refused; correction only via linked reversal netting zero | 02-02 | **missing** |
| GC-06 | Partial payment and aging | Balance reduced exactly; correct bucket | 02-03, 08-03 | **missing** |
| GC-07 | Cheque lifecycle incl. bounce | Return reverses the collection posting; custody history intact | 08-02 | **missing** |
| GC-08 | Representative payroll case | Net pay, employee liability and employer cost match the approved sheet | 09 acceptance | **missing** |
| GC-09 | Transfer + count variance + landed cost | Inventory quantity **and** value reconcile to the ledger | 07 acceptance | **missing** |
| GC-10 | E-invoice accepted / rejected / timeout / duplicate | Correct terminal status each time; rejected never becomes accepted; timeout reconciles before resend; replay creates no second submission | 04 acceptance, 17-03 | **missing** |
| GC-11 | Tenant isolation and permissions | Tenant B cannot reach Tenant A by id, list, report or API; salesperson cannot post; auditor cannot write | 15 acceptance | ✓ (unit scope only — extend to HTTP in W-22) |
| GC-12 | Concurrent reservation | Two simultaneous requests for one unit: exactly one succeeds, stock never negative | 07-05 | **missing** |

GC-03, GC-04 and GC-05 are cheap: the ledger already refuses them; the tests simply do not exist.

---

## 10. Non-code prerequisites

Seven items cannot be closed by commits. They stay in the register with an owner and a date, and are listed here so nobody discovers them at the end.

| ID | Item | Clause | Owner | Deliverable | Effort |
|---|---|---|---|---|---|
| N-01 | Ratify the platform by decision record, including both clause adaptations | 12-01, 12-04, 13-05 | Engineering lead | Signed decision record in the decision-record directory | 2 d |
| N-02 | Dated legal requirements matrix: official source, effective date, affected taxpayers, per rule | 03-05, 20-04 | Jordanian tax specialist + compliance owner | Signed register | ~5 accountant-days |
| N-03 | Accountant sign-off on posting and tax results | 17-05 | Jordanian accountant | Signed golden-case sheet with the twelve numbers | 2 accountant-days |
| N-04 | Independent security review / penetration test, zero open critical or high | 15 acceptance | External firm | Report + remediation closure | 3–5 weeks |
| N-05 | Rounding and money policy written into the accounting manual | 02-06, 19-04 | Engineering + accountant | Manual section | 1 d |
| N-06 | Pilot parallel run: control totals legacy versus Watheeq | 17-05, G3 | Product owner | Reconciled control totals report | 1–2 weeks |
| N-07 | Live e-invoicing credentials and a production submission transcript set | 04 acceptance | Integration owner | Accepted, rejected, timeout, duplicate and return transcripts | external |

**Engineering's obligation is to make each of these a one-day exercise for the person who owns it**: a report that prints the reconciliation, a golden-case sheet that prints with the numbers, an audit log that answers "who approved this and when".

---

## 11. Sequencing, gates and definition of done

### 11.1 Phases and exit gates

| Phase | Scope | Exit criterion | Gate |
|---|---|---|---|
| **0 · Stabilise** | B-01…B-05, W-01…W-07 | Clean clone runs the suite; every route has a permission; the register exists | **G1** |
| **1 · Financial core** | W-08…W-22 | Every P0 financial transaction balances end to end; periods and tax rules are effective-dated; AR control ties | **G2** |
| **2 · Compliance & supply chain** | W-23…W-35 | Accepted / rejected / timeout / duplicate evidence exists; inventory reconciles to the ledger | **G3** |
| **3 · Revenue & treasury** | W-36…W-46 | Quote-to-collection traced end to end; bank reconciliation provable | — |
| **4 · Modules** | W-47…W-58 | Each module posts through the common ledger and passes its end-to-end test | — |
| **5 · Hardening** | W-59…W-65 | Zero critical or high defects; evidence bundle produced; sign-offs recorded | **G4** |
| **6 · Unclaimed surfaces** | W-66…W-70 | Every routed module in Appendix C is either permissioned, tested and bilingual, or explicitly deleted by decision | — |

A phase does not start until the previous gate's evidence exists. That rule is the only thing that prevents a second 59%.

### 11.2 Definition of done — per work order

- [ ] Behaviour implemented; no dead code left behind.
- [ ] Test written, named for the clause, and red before the change.
- [ ] Test green in the same command the pipeline runs.
- [ ] No existing test weakened, skipped or deleted to pass.
- [ ] Money formatted through the single entry point at 3 decimals.
- [ ] All new user-facing strings bilingual.
- [ ] Every new route carries a declared permission.
- [ ] Every new table has a tenant column and a tenant-scoped query path.
- [ ] Audit row written for any state change that matters.
- [ ] Traceability register row updated with clause, test and file.
- [ ] Commit message names the work-order ID.

### 11.3 Definition of done — per phase

- [ ] Every work order in the phase satisfies 11.2.
- [ ] Gate evidence exists as an artifact, not as a conversation.
- [ ] The score is recomputed from the register and published; the number may go **down** when a claim is found to be unsupported, and that is correct behaviour.
- [ ] Known limitations are written down before the phase closes, not after the next audit finds them.

---

## 12. Traceability register — the template

The register is the single source of truth for the percentage. One hundred rows, one per sub-requirement. Do not quote a score that is not computed from it.

| Clause | Requirement (short) | Status | Test | Evidence | Owner | Note |
|---|---|---|---|---|---|---|
| 01-04 | Operating timezone is Asia/Amman | 0 | `operating_timezone_is_amman` | pipeline run | — | Currently UTC |
| 02-02 | Lifecycle transition map enforced | ½ | `lifecycle_transition_matrix` | — | — | Column exists, map does not |
| 03-01 | Effective-dated rules; zero-rated vs exempt | ½ | `zero_rated_and_exempt_post_differently` | — | — | Lookup works, categories do not |
| 04-04 | Timeout reconciled before resend | ½ | `timeout_enters_uncertain…` | — | — | Resends unreconciled |
| 15-01 | Permission matrix scoped by company and branch | ½ | `every_route_has_a_declared_permission` | — | — | 9 of 157 routes |

**Rules for the register:** status is `0`, `½` or `✓` and nothing else. `✓` requires a test name **and** an evidence link. A row with a test but no evidence link is `½`. A row whose test does not fail when the behaviour is removed is `0`, regardless of what the test is called.

---

## 13. Handover prompt for the implementing agent

Paste this with the repository attached. It is written to constrain the agent, not to motivate it.

> You are implementing `docs/GAP-REPORT-100.md` against *Jordan ERP Specification v2.0*. Work strictly in the order given: blockers `B-01…B-05`, then cross-cutting defects `CT-01…CT-21`, then work orders in phase order. Appendix C is the surface index: every module and every screen in the system with the clause and work order that covers it, and §C.4 gives the commands that regenerate the lists it was built from. Do not start Phase 1 until every Phase 0 gate item is green.
>
> **Fixed constraints:** the implementation language and the database engine are permanent. Do not propose, evaluate or perform a migration of either. Do not add a framework or dependency for something the platform already does. Do not restructure directories or rename modules.
>
> **Per work order:** read the item, find the cited files, write the failing test first, implement the minimum change that makes it pass, run the smallest relevant check, and update the traceability register with the clause, test name and file. One commit per work order, message starting with the work-order ID.
>
> **Forbidden:** weakening, skipping or deleting an existing test; fabricating schema inside a test to make it pass; committing a token-gated diagnostics script; leaving money at two decimals; adding an Arabic-only user-facing string; adding a route without a declared permission.
>
> **If a clause appears impossible on this platform:** do not invent a workaround silently. Write the conflict into a decision record with the mechanism you propose, mark the register row `½`, and stop for approval.
>
> **Report at the end of each phase:** work orders closed, tests added, what the suite ran, what you did not verify, and the recomputed score from the register.

---

## Appendix A — Clause adaptations on the fixed platform

Two clauses prescribe a mechanism this platform cannot supply. The requirement is met by a different mechanism, and the substitute is what the acceptance test exercises. Both must appear in the decision record (`N-01`) or they count as undocumented deviations.

| Clause | Prescribed | Met here by | Proven by |
|---|---|---|---|
| **12-04** | A message broker and long-running background workers | Transactional outbox + scheduled relay (`P-2`), idempotency keys, resumable jobs, exponential backoff, backlog-age metric | GC-10 plus a test that interrupts the relay mid-batch and asserts no duplicate submission and no lost event |
| **13-05** | Database-level row security | Tenant-scoped query builders, composite tenant foreign keys, data constraints, hard 403 on missing context, append-only audit, HTTP isolation suite | GC-11 plus `W-22` over every list, detail, report and API route for two tenants |

Nothing else in §12 is waived: modular monolith, explicit service interfaces, no cross-module ledger writes, idempotency, structured logs, correlation IDs, health checks and no external call inside an open transaction are all satisfied as written, and `W-62`/`W-63` make three of them enforceable rather than aspirational.

---

## Appendix B — Evidence index format

Every release produces one bundle. A stranger must be able to check the claim without talking to the team.

```
release-<version>/
  suite.txt            full test output with counts and duration
  coverage.txt         clause -> test -> file -> pass/fail
  golden-sheet.pdf     the twelve cases with numbers, for accountant signature
  dashboard.txt        recomputed score, section by section
  known-issues.md      open defects by severity, with owner and date
  decisions.md         platform decision record and both adaptations
  security.txt         review status and open findings
  migration.log        dry run output and rollback proof
```

---

## Appendix C — Surface index: every module, every screen

This appendix exists because the question "does the report cover the whole system?" has to be answerable by inspection rather than by trust. Every module in the running application appears below, **including the modules the specification never names**. A module with no clause is still listed; it is marked as such rather than dropped, and the decision to keep or cut it is recorded in `N-01`.

### C.1 Modules

| Module | Route prefix / names | Screens & controllers | Clause | Covered by |
|---|---|---|---|---|
| Authentication and first-run setup | `/setup`, `/login`, `/login/mfa`, `/logout` | 3 views, `AuthController` (MFA with hashed OTP, throttled) | 15-02 | `CT-14` |
| Dashboard | `erp.dashboard` | `erp/dashboard.blade.php` | 16-01 | `CT-04`, `W-56` |
| Chart of accounts, journals, definitions | `erp.accounts`, `erp.journals.*`, `erp.definitions` | 3 views, `JournalService`, `AccountResolver` | 02-01, 02-02 | `W-08`, `W-09` |
| Invoicing (sales and purchase) | `erp.invoices`, `erp.invoices.editor`, `erp.invoices.print`, `erp.invoices.reverse`, `erp.invoicing.hub` | 5 views, `PostingService`, `TaxEngineService` | 02-02, 02-03 | §02, `W-14` |
| E-invoicing (JoFotara) | `erp.jofotara.*`, `erp.invoices.jofotara.submit`, `erp.invoices.ubl.xml` | 1 view, `JoFotaraService`, `ProcessJoFotaraOutbox` | 04-01…04-05 | `CT-09`, `W-23…W-27` |
| Quotations and sales orders | **no route** — `SalesOrderController` unreferenced | — | 05-02 | `W-36`, `W-69` |
| CRM | `erp.crm.index`, `erp.crm.store` | `crm/index.blade.php`, `CrmController` | 05-01 | `CT-06`, `W-38` |
| Contacts and statements | `erp.contacts`, `erp.contacts.editor`, `erp.contacts.statement` | 3 views | 05-03 | `W-15`, `W-37` |
| Phonebook | `erp.phonebook`, `erp.phonebook.store` | `phonebook.blade.php` | none | `W-68` |
| Notepad and tasks | `erp.notepad`, `.store`, `.toggle` | `notepad.blade.php` | none | `W-68` |
| Price lists and bulk repricing | `erp.price_lists`, `.update`, `erp.price_adjustment.*` | 2 views | 05-03, 07-04 | `W-68` |
| Products and catalogue | `erp.products`, `erp.products.editor`, `erp.products.lookup` | 3 views | 07-01 | `CT-06`, `W-32` |
| Inventory: stock count, transfer, dispatch | `erp.stock_count.*`, `erp.transfers.*`, `erp.dispatches.*` | 3 views, `FifoInventoryService` | 07-02…07-05 | `W-33…W-35` |
| Procurement and three-way match | `erp.procurement.*` | `procurement/three_way_matching.blade.php`, `ThreeWayMatchService` | 06-02 | `W-28`, `W-30` |
| Landed costs | `erp.landed_costs`, `.store` | `landed_costs/index.blade.php`, `LandedCostController` | 06-03 | `CT-06`, `W-31` |
| Manufacturing and BOM | `erp.manufacturing`, `.store` | 2 views in `erp/manufacturing*`, `ManufacturingController` | 11-03 | `W-53`, `W-69` |
| POS: register, tables, campaigns, shifts, options, reports | `erp.pos`, `.hub`, `.tables`, `.campaigns`, `.shifts.*`, `.options`, `.reports` | 7 views, `PosController` (12 methods) | 11-01 | `W-51`, `W-67` |
| Banking and reconciliation | `erp.banking.reconciliation.*` | 1 view, `BankingController` | 08-01 | `W-40` |
| Cheques | `erp.cheques`, `.store`, `.transition` | 1 view, `ChequeService`, `cheque_movements` | 08-02 | `W-41` |
| Vouchers, payments, instalments | `erp.vouchers*` | 5 views | 02-03, 08-03 | `W-14`, `W-42` |
| Expenses | `erp.expenses`, `.store` | `expenses.blade.php` | 02-03 | `W-14` |
| Fixed assets | `erp.fixed_assets`, `.store`, `erp.assets.hub`, `.depreciate.run` | 2 views | 11-02 | `W-52` |
| HR: employees, payroll, salary, termination, vouchers, settings, biometric | `erp.hr.*` | 9 views, `PayrollService` | 09-01…09-04 | `W-47`, `W-48`, `W-69` |
| Projects and BOQ | `erp.projects`, `.store` | `projects/index.blade.php` | 10-01…10-03 | `W-49`, `W-50` |
| Field service | `erp.field_service`, `.store`, `.status` | `field_service/index.blade.php`, `FieldServiceController` | 10-04 | `CT-06`, `W-50` |
| Hotels and hospitality | `erp.hotels`, `.store`, `erp.hotels.guests`, `.store` | 2 views | none | `W-66` |
| Reports and exports | `erp.reports`, `.account_statement`, `.aging`, `.customer_statement`, `.stock_ledger`, `.cheques`, `.excel` | 6 report views, `ReportsController` | 02-05, 05-03 | `CT-06`, `W-16` |
| Taxes and tax settings | `erp.taxes`, `erp.taxes.settings` | `taxes.blade.php`, `TaxEngineService` | 03-01…03-05 | `W-17…W-20` |
| Currencies | `erp.currencies`, `.store` | `currencies.blade.php` | 13-01 | §8 (`exchange_rates`) |
| Settings: preferences, print options | `erp.settings.*` | 2 views | 16-02 | `W-57` |
| Tenant customizer | `erp.customizer`, `.update` | `customizer.blade.php`, `AdminController` | none | `W-68` |
| Users, roles, permissions | `erp.admin`, `.permissions.*`, `.users.*` | 2 views, `PermissionService` | 15-01 | `W-06` |
| Tenant and user switching | `erp.tenants.switch`, `erp.users.switch` | in layout | 13-05 | `W-22` |
| AI assistant | `erp.ai.assistant` | 1 view, `AiReadOnlyGuardService` | 16-03, 16-04 | `W-58` |
| E-commerce sync | **no route, no caller** — `EcommerceSyncService` is referenced by nothing in the application | — | 11-04 | `W-54`, `W-69` |
| API v1 | `/api/v1/*`, `/api/v1/health` | `ApiV1Controller` | 14-01, 14-02 | `W-44` |
| Server-sent events | `erp.stream` | `ErpController::stream` | 16-02 | `CT-06`, `W-69` |
| Scheduled jobs | `ProcessJoFotaraOutbox` (`everyMinute()->withoutOverlapping()`) | `routes/console.php` | 12-04 | `W-23` |
| Liveness | `/up` (framework) | `bootstrap/app.php:13` | 12-04 | `CT-11`, `W-62` |
| Diagnostic script in the webroot | `public/live_audit.php`, token in the query string | 51 lines | 15-02 | `B-02` |

### C.2 Every screen type is accounted for

88 `GET` declarations produce: 74 view files rendered by 15 controllers, plus 7 JSON/SSE endpoints (`erp.products.lookup`, `erp.stream`, `/api/v1/*`, `/api/v1/health`, `/up`), plus 2 download routes (`erp.invoices.ubl.xml`, `erp.reports.excel`), plus the webroot diagnostic (`B-02`). There is no screen in this application that is not in the table above.

### C.3 The seven screens a user cannot reach

`erp.crm.index`, `erp.field_service`, `erp.landed_costs`, `erp.reports.cheques`, `erp.reports.stock_ledger`, `erp.products.lookup`, `erp.stream`. Full detail, with controllers, in `CT-06`. Everything else in Appendix C.1 is linked from the interface, either in the master navigation or from another screen.

### C.4 Regenerating these lists

These are the two commands the tables above were built from. Run them after any change; if a name appears in the first output and not in this appendix, the appendix is out of date.

```
# every declared route name
grep -ohE "name\('erp\.[a-z0-9._]+'" routes/web.php | sed "s/name('//;s/'//" | sort -u

# every route name linked from a view — the difference is the unreachable set
grep -rhoE "route\('erp\.[a-z0-9._]+'" resources/views | sed "s/route('//;s/'//" | sort -u
```

---

## Appendix D — File-by-file coverage

Every application file appears here with the register item that covers it. If a file is missing from this table, it was not audited — this is the list to check the report against, not a summary of it.

### D.1 Controllers — 14 files plus one concern, 188 public methods

| File | Methods | Role | Covered by |
|---|---|---|---|
| `app/Http/Controllers/ErpController.php` | 125 | Every module not given its own controller: invoices, vouchers, journals, accounts, products, stock, cheques, expenses, assets, HR, hotels, contacts, notepad, phonebook, price lists, dispatches, stream | `CT-21` (split), then §5 per module |
| `app/Http/Controllers/PosController.php` | 12 | Register, hub, tables, campaigns, shifts, options, reports | `W-51`, `W-67` |
| `app/Http/Controllers/AdminController.php` | 9 | Customizer, users, permission matrix | `W-06`, `W-68` |
| `app/Http/Controllers/ApiV1Controller.php` | 9 | `/api/v1` reads and a static health answer | `W-44`, `CT-11` |
| `app/Http/Controllers/AuthController.php` | 7 | Setup, login, MFA (hashed OTP, throttled), logout | `CT-14` |
| `app/Http/Controllers/ReportsController.php` | 7 | Account statement, aging, customer statement, stock ledger, cheques, export | `CT-06`, `W-16` |
| `app/Http/Controllers/JoFotaraController.php` | 6 | Submission settings, hub, batch submit, retry | `W-23…W-27` |
| `app/Http/Controllers/FieldServiceController.php` | 3 | Orders, status transitions | `CT-06`, `W-50` |
| `app/Http/Controllers/BankingController.php` | 2 | Reconciliation screen and store | `W-40` |
| `app/Http/Controllers/CrmController.php` | 2 | Leads | `CT-06`, `W-38` |
| `app/Http/Controllers/LandedCostController.php` | 2 | Allocation | `CT-06`, `W-31` |
| `app/Http/Controllers/ManufacturingController.php` | 2 | BOM and voucher | `W-53` |
| `app/Http/Controllers/SalesOrderController.php` | 2 | **Reachable by no route** | `W-69` |
| `app/Http/Controllers/Concerns/ResolvesTenant.php` | — | Tenant resolution shared by controllers | `W-22` |
| `app/Http/Controllers/Controller.php` | 0 | Base class | — |

### D.2 Middleware — 3 files

| File | Role | Covered by |
|---|---|---|
| `app/Http/Middleware/WatheeqAuthMiddleware.php` | First-run redirect, session check, admin path check, module gate | **`CT-17`** (module gate denies only cashiers) |
| `app/Http/Middleware/EnforcePermission.php` | Fail-closed permission gate on 9 routes | `B-05`, `W-06`, `CT-13` |
| `app/Http/Middleware/GzipAndPerformanceMiddleware.php` | Static-asset caching headers and gzip | No defect found; note that it sets `no-cache, private` on every non-asset response, which is correct for financial figures |

### D.3 Services — 22 files

| File | Role | Covered by |
|---|---|---|
| `Accounting/PostingService.php` | Invoice, voucher, journal posting; reversal | §3.2, `W-08`, `W-09` |
| `Accounting/JournalService.php` | Balanced journal creation | §3.2 (works; keep) |
| `Accounting/AccountResolver.php` | Posting role to account mapping | `W-14` |
| `Accounting/TaxEngineService.php` | Effective-dated tax lookup | `W-17`, `W-18`, `W-19` |
| `Accounting/FifoInventoryService.php` | FIFO valuation layers | `W-33`, `W-35` |
| `Accounting/InventoryService.php` | Stock movements | `W-34` |
| `Accounting/ChequeService.php` | Cheque state machine | `W-41` |
| `Accounting/ApprovalService.php` | Approval log writes, status | `W-10`, `CT-07` |
| `Accounting/AuditService.php` | Audit writes | `CT-10` |
| `Accounting/DocumentNumberService.php` | Numbering | `W-32` — check it reads `serial_numbers` / `document_sequences`, both currently unwired |
| `Accounting/PayrollService.php` | Payroll run | `W-47` |
| `Accounting/PeriodGuard.php` | Closed-period rejection (fiscal-year grain) | `W-11`, `W-12` |
| `Accounting/ThreeWayMatchService.php` | PO / receipt / invoice match | `W-28` |
| `Accounting/Money.php` | Money value object | `CT-02`, `CT-16` |
| `Accounting/AccountingException.php` | Domain base exception | `CT-18` |
| `Accounting/PeriodClosedException.php` | Closed period | `CT-18` |
| `Accounting/InsufficientStockException.php` | Stock refusal | `CT-18` |
| `Accounting/UnmappedPostingRoleException.php` | Missing account mapping | `CT-18` |
| `JoFotaraService.php` | Submission payload and transport | `W-23…W-26` |
| `Integrations/EcommerceSyncService.php` | Order sync | **`W-69`** — referenced by nothing at all |
| `Security/PermissionService.php` | Permission checks | `W-06`, `CT-17` |
| `Security/AiReadOnlyGuardService.php` | AI tool guard | `W-58` |

### D.4 Everything else in `app/`

| File | Role | Covered by |
|---|---|---|
| `app/Console/Commands/ProcessJoFotaraOutbox.php` | Outbox relay, backoff, `dead` at 5 | `CT-09`, `W-23`, `W-24` |
| `app/Models/User.php` | **The only model for 84 tables** — everything else uses the query builder | `13-01`…`13-05`; no casts mean money returns as strings and dates as strings: `CT-02`, `CT-16` |
| `app/Providers/AppServiceProvider.php` | Container registration | No gap of its own; re-read when `CT-21` splits `ErpController` |

### D.5 Tests — 8 files, 21 tests, 0 feature tests

| File | Tests | What it proves |
|---|---|---|
| `tests/Unit/DocumentLifecycleAndOutboxTest.php` | 7 | Lifecycle and relay — **but fabricates the schema in `setUp()`** (`B-03`) |
| `tests/Unit/LedgerAndIsolationTest.php` | 3 | Balanced entries, two-tenant isolation |
| `tests/Unit/Phase1FinancialCoreTest.php` | 3 | Financial core |
| `tests/Unit/GoldenCasesTest.php` | 2 | GC-01 and GC-02 (five cases, two test methods) |
| `tests/Unit/Phase2SupplyChainTest.php` | 2 | Supply chain |
| `tests/Unit/Phase4P1AndAiTest.php` | 2 | Module and AI paths |
| `tests/Unit/Phase3RevenueTreasuryTest.php` | 1 | Revenue and treasury — one test for a whole phase |
| `tests/Unit/Phase5EcommerceTest.php` | 1 | E-commerce — one test for a whole phase |

`tests/Feature/` does not exist. Nothing exercises HTTP: no route test, no middleware test, no auth test, no permission test. That is why `CT-17`, `CT-18` and `CT-19` survived to this report — none of them is visible to a unit test.

### D.6 Migrations and views

34 migrations create 84 tables: the missing ones are in §8, the unwired ones in §3.3, the precision problem in `CT-16`, the missing constraints in `CT-15`. The 74 views are mapped by module in Appendix C.1, with the seven unreachable screens in C.3.

---

## Appendix E — Every number in this report, and the command that produces it

This table exists so the report can be audited without trusting its author. Each count was taken on 2 December 2026 from the working tree; the command in the third column regenerates it.

| Claim | Value | Command (from the application directory) |
|---|---|---|
| Application files | 43 | `find app -name '*.php' | wc -l` |
| Controllers | 14 (+1 concern) | `ls app/Http/Controllers/*.php | wc -l` |
| Controller methods | 188 | `grep -rh 'public function' app/Http/Controllers/*.php | wc -l` |
| Services | 22 | `find app/Services -name '*.php' | wc -l` |
| Migrations | 34 | `ls database/migrations | wc -l` |
| Tables | 84 | `grep -rho 'Schema::create' database/migrations | wc -l` |
| Views | 74 | `find resources/views -name '*.blade.php' | wc -l` |
| `GET` declarations | 88 | `grep -c 'Route::get' routes/web.php` |
| Route declarations | 157 | `grep -c 'Route::' routes/web.php` |
| Named `erp.*` routes | 138 | `grep -ohE "name\('erp\.[a-z0-9._]+'" routes/web.php | sort -u | wc -l` |
| Routes with a permission gate | 9 | `grep -c 'EnforcePermission' routes/web.php` |
| Routes using `can:` | 0 | `grep -c 'can:' routes/web.php` |
| Unreachable screens | 7 | Appendix C.4, second command |
| Tests / assertions | 21 / 47 | the suite command in `.github/workflows/ci.yml` |
| Test files | 8 | `ls tests/Unit/*.php | wc -l` |
| Feature tests | 0 | `ls tests/Feature` (absent) |
| Golden cases implemented | 5 of 12 | §9 |
| Money at two decimals | 126 | `grep -rho 'number_format([^)]*, 2)' resources/views app | wc -l` |
| Money at three decimals | 83 | `grep -rho 'number_format([^)]*, 3)' resources/views app | wc -l` |
| Money columns at `decimal(15,2)` | 65 | `grep -rhoE "decimal\('[^']*', 15, 2\)" database/migrations | wc -l` |
| Money columns at `decimal(15,3)` | 52 | `grep -rhoE "decimal\('[^']*', 15, 3\)" database/migrations | wc -l` |
| Foreign-key columns | 44 `foreignId`, 43 `constrained` | `grep -rho 'foreignId(' database/migrations | wc -l` |
| Loose integer reference columns | ≈ 39 | 83 `unsignedBigInteger` minus 44 `foreignId` |
| Composite tenant keys | 0 | `grep -rho 'foreign([' database/migrations | wc -l` |
| Indexes | 131 | `grep -rho -- '->index(\|->unique(' database/migrations | wc -l` |
| Paginated list views | 1 | `grep -rc 'paginate(' app/Http/Controllers/` |
| `catch` blocks in controllers | 22, of which 8 catch `\Throwable` | `grep -rc 'catch (' app/Http/Controllers/*.php` |
| Controllers with no `catch` block | 13 of 14 | the same command, counting zeroes |
| Custom exception classes | 4 | `find app -name '*Exception.php'` |
| Translation catalogues | 0 | `ls lang` (absent) |
| Brand colour occurrences | 832 | `grep -rho '#1F2E4A' resources/views | wc -l` |
| Scheduler / worker documentation | 0 | no runbook; see `CT-20` |

If a number here disagrees with a number in the body of the report, the command wins and the report is wrong. That is the intended direction of trust.

---

**Prepared from a direct audit of the working tree on 2 December 2026.** Everything asserted in §3 and §5 was read from the repository at that revision; nothing was taken from a prior report. Where a claim could not be verified without running the suite, it is marked as an estimate rather than a result. The two specification hashes at the top exist so that this report can be re-validated against the exact documents it was written from.

**One honest sentence:** the remaining 41 points are not 41% more features — roughly half of them are evidence and wiring for work that already exists, and those are the cheapest points in the document. The expensive half is Phase 3 and Phase 4. Do Phase 0 properly and the number becomes trustworthy; skip it and it becomes another estimate nobody believes.

