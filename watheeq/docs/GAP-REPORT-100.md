# Watheeq ERP — Gap Report: Everything Missing to Reach 100%

**Document** GAP-100 · **Version** 2.0 · **Date** 3 December 2026 (re-audit)
**Supersedes** v1.0 of 2 December 2026. The work orders are unchanged; every status, score and count below has been re-verified against the working tree at commit-clean state on 3 December 2026.
**Reference** Jordan ERP Master Software Requirements & Development Specification **v2.0** (26 Nov 2026) + Visual Guide **v3.0**
**Audience** The implementing engineer or AI agent that will close these gaps, and the QA reviewer who will accept the work.
**Headline** Verified score **≈ 60 / 100** (upper bound **≈ 63**). Remaining build effort **≈ 262 developer-days**. **3 work orders are closed, 27 are partially built, 40 are untouched.** Nothing here requires changing the implementation language or the database engine.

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

`B` → `CT` → `W` in phase order (§11), starting from the ordered list in §14.3 and skipping every item marked DONE. Do not start Phase 2 while any Phase 1 golden case is red. The phase gates are the mechanism that stopped the last two attempts from converging; skipping them is how the score reached 59% without anyone noticing.

### 0.5 What "complete" means here, and how far the granularity goes

This document is complete at **clause level** and at **screen level**. It is not exhaustive at **line level**, and no honest audit of 56 application files, 138 named routes and 94 tables can be, in a document a person will read.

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

### 0.7 What changed in this revision, and how to read a status line

This revision was produced by re-reading the working tree, not by trusting the previous report or a change log. Three things are new:

1. **Every `B`, `CT` and `W` item now carries a status line** — `DONE`, `PARTIAL` or `OPEN` — with the file evidence that produced it. The status is a statement about the *application*, not about the existence of a file. A service class that no other file imports is **OPEN**, however complete it looks; §14 lists every such orphan.
2. **The scores in §2.2 and §5 were recomputed** against that evidence. The score moved from ≈ 57–59 to ≈ 60 (upper ≈ 63) — about four points, almost all of it from evidence and permissions work, none of it from new accounting depth.
3. **Ten tests were found that pass without testing the application.** They are named in §14.1 with the reason each is worth `0` under the rule in §2.1. If an agent counts them as evidence, the score is inflated by roughly three points and the next audit will remove those points again.

Status vocabulary, used identically everywhere:

| Status | Meaning |
|---|---|
| **DONE** | Behaviour is wired into the running application, a test exercises it, and the evidence path exists. |
| **PARTIAL** | Some of it exists — a schema, a service, a config value, a test that proves only part — but the acceptance criteria below are not met. The status line names what is present and what is absent. |
| **OPEN** | Nothing usable exists, or what exists is dead code with no caller. |

**A `PARTIAL` item is not half-paid unless the sub-requirement it closes is genuinely half-done.** §2.1 is the authority; the status line only tells you where to start reading.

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

Recomputed on 3 December 2026 from the evidence in the status lines, using the rule in §2.1. The margin of error is roughly ±3 points. The traceability register (§12) replaces this table with a clause-by-clause number as soon as it is complete.

| § | Section | Pts available | v1.0 | **3 Dec** | Gap |
|---|---|---|---|---|---|
| 01 | Scope & governance | 5 | 3.2 | **3.4** | 1.6 |
| 02 | Financial accounting | 5 | 3.0 | **3.0** | 2.0 |
| 03 | Jordan tax engine | 5 | 3.2 | **3.2** | 1.8 |
| 04 | E-invoicing | 5 | 3.4 | **3.4** | 1.6 |
| 05 | Sales & CRM | 5 | 3.0 | **3.0** | 2.0 |
| 06 | Purchasing & imports | 5 | 3.2 | **3.2** | 1.8 |
| 07 | Inventory & warehouse | 5 | 3.0 | **3.0** | 2.0 |
| 08 | Banking & cheques | 5 | 3.4 | **3.4** | 1.6 |
| 09 | HR & payroll | 5 | 3.0 | **3.0** | 2.0 |
| 10 | Projects & field service | 5 | 2.4 | **2.4** | 2.6 |
| 11 | Additional modules | 5 | 2.8 | **2.9** | 2.1 |
| 12 | Architecture | 5 | 3.2 | **3.4** | 1.6 |
| 13 | Data model | 5 | 3.6 | **3.6** | 1.4 |
| 14 | API & workflow | 5 | 2.2 | **2.2** | 2.8 |
| 15 | Security & privacy | 5 | 3.6 | **3.8** | 1.2 |
| 16 | Reporting, UX & AI | 5 | 2.6 | **2.6** | 2.4 |
| 17 | Testing & release gates | 5 | 2.2 | **2.8** | 2.2 |
| 18 | Roadmap & staffing | 5 | 3.0 | **3.0** | 2.0 |
| 19 | Commercial, migration, handover | 5 | 2.4 | **2.6** | 2.4 |
| 20 | References & open decisions | 5 | 2.4 | **2.4** | 2.6 |
| | **Total** | **100** | ≈ 59 | **≈ 60** | **≈ 40** |

**Why 60 and not 63.** The table above is the conservative reading: it pays only for behaviour that is wired in and covered by a test that would fail if the behaviour were removed. Three items push the number up for a lenient reviewer — the lifecycle map (`CT-07`), the audit triggers (`CT-10`) and the outbox idempotency key (`W-24`) — but none of them is exercised through the application, so they are held at `PARTIAL` here. A reviewer who accepts "class exists + test exists" would score ≈ 63; a reviewer who requires an HTTP-level test would score ≈ 58. Both are on the record so the number cannot drift silently.

**The honest shape of the last 40 points.** 126 money call sites still render two decimals while the schema stores three (`CT-02`, `CT-16`), and a dashboard still draws `78%`/`35%`/`52%` bars with three real totals (`CT-04`). These are not "more features"; they are the difference between a system that adds up and one that prints totals. They are also among the cheapest points in the document.

### 2.3 The shape of the remaining 40 points

| Category | Points | Character |
|---|---|---|
| Evidence and governance (tests, traceability, approvals, documents) | ≈ 14 | Cheap per point, high leverage, no new modules |
| Configurability and correctness (decimals, tenant palette, lifecycle wiring, tax snapshot, reconciliation) | ≈ 9 | Small diffs across many files; the highest defect-risk area |
| Depth inside modules that already exist (payroll rules, project costing, bank accounts, serials, requisitions) | ≈ 12 | Tables exist, wiring does not — see §14.2 |
| New modules and surfaces (API, attachments, subscriptions, contracts) | ≈ 5 | Straight-line build work |

Two facts decide the order of work. First, **thirteen tables were created since v1.0 and none of them is read or written by a single line of application code** (§14.2); that is five points of §11/§06 that look built and score zero. Second, **five services exist that no other file imports** (`DocumentLifecycleService`, `TaxEngineService`, `ApprovalService`, `YearEndCloseService`, `OptimisticLockService`); the tests that cover them call the class directly, so they pass while the screens never reach the code. Both are the same defect wearing different clothes: *built, not connected*.

---

## 3. Verified baseline — what is actually there

This section exists so the implementing agent does not rebuild what already works, and so nobody argues about the starting number.

### 3.1 Inventory — measured 3 December 2026

| Measure | v1.0 | **Now** | How it was counted |
|---|---|---|---|
| Application source files | 43 | **56** | `find app -name '*.php'` |
| Schema migrations | 34 | **38** | `ls database/migrations` |
| Tables created | 84 | **94** | `grep -rho 'Schema::create' database/migrations` |
| Views | 74 | **74** | `find resources/views -name '*.blade.php'` |
| Web route declarations | 157 | **157** | `grep -c 'Route::' routes/web.php` |
| Routes with permission middleware | 9 | **9** | `grep -c 'EnforcePermission' routes/web.php` |
| Routes using `can:` | 0 | **0** | `grep -c 'can:' routes/web.php` |
| Automated tests | 21 / 47 assertions | **47 tests / 248 assertions, all passing** | `php artisan test` |
| Test files | 8 unit, 0 feature | **25 (20 unit, 5 feature)** | `find tests -name '*Test.php'` |
| Golden cases implemented | 5 of 12 | **5 of 12** — GC-06…GC-10 and GC-12 were added after v1.0, but four of them assert arithmetic on constants instead of posting through the app (§14.1) | §9 |
| Money formatted to 2 decimals | 126 | **126** | `grep -rho 'number_format([^)]*, 2)'` |
| Money formatted to 3 decimals | 83 | **84** | `grep -rho 'number_format([^)]*, 3)'` |
| Call sites through the money helper | 0 | **60** | `grep -rn 'Money::'` |
| Dominant brand colour `#1F2E4A` | 832 | **837** | `grep -rho '#1F2E4A' resources/views` |
| Named `erp.*` routes | 138 | **138** | `grep -ohE "name\('erp\."` |
| Controllers | 14 (+1 concern) | **14 (+5 traits, 13-line controller)** | `ls app/Http/Controllers/*.php` |
| Controller public methods | 188 | **188** | `grep -rh 'public function'` |
| Service classes | 22 | **28** | `find app/Services -name '*.php'` |
| Services with **no caller** outside their own file | 0 known | **8 of the 16 checked** — lifecycle, tax engine, approval, year-end, optimistic lock, three-way match, FIFO, aging | `grep -rl <Service> app` |
| Translation catalogues | 0 | **6 files — `ar` and `en` × accounting, messages, nav** | `find lang -type f` |
| Translation calls in views | 0 | **0** — the catalogues exist and nothing uses them | `grep -rn '__(' resources/views` |
| `decimal(15,2)` money columns | 65 | **65** | `grep -rhoE "decimal\('[^']*', 15, 2\)"` |
| `decimal(15,3)` money columns | 52 | **62** | `grep -rhoE "decimal\('[^']*', 15, 3\)"` |
| `foreignId` / `constrained` | 44 / 43 | **44 / 43** | same |
| Composite foreign keys | 0 | **0** | `grep -rho 'foreign(\[' database/migrations` |
| Loose `unsignedBigInteger` reference columns | 104 | **104** | same |
| Paginated list screens | 1 | **1** | `grep -rc 'paginate(' app/Http/Controllers/` |
| `catch` blocks in controllers | 22 (8 `\Throwable`) | **22, 20 of which print `getMessage()`** | `grep -rn 'getMessage()' app/Http/Controllers` |
| Custom exception classes | 4 | **4** | `find app -name '*Exception.php'` |
| Screens reachable only by URL | 7 | **7** (controllers render 56 distinct view names; 74 view files exist) | Appendix C.3 |
| Largest single file in `app/` | `ErpController` 2,834 | **`HasAccountingAndTaxActions` 1,077** | `wc -l` |
| CI jobs | lint + test | **lint + test — still no migration dry run, no isolation gate** | `.github/workflows/ci.yml` |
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

> **Re-verified 3 December 2026.** The authoritative current list of unread tables is **§8.2** (13 tables added since v1.0, all with zero references). The rows below are the v1.0 measurement and are kept for comparison; where they disagree with §8.2, §8.2 is the newer reading.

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
> **Status 3 Dec 2026 — DONE.** The tree is committed and `git status` is empty. `public/index.php` is the only public entry point left in the audit path. Acceptance is met; the fresh-clone check is still manual because the pipeline does not run it.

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
4. Confirm the pipeline runs 47 tests and is green. Paste the pipeline run link into the traceability register.
5. Commit `docs/` separately.

**Acceptance:** a fresh clone at `HEAD` passes 47 tests without any local file. `git status` is clean except ignored files.

**Test:** the pipeline itself is the test. Verify the run count, not just the green badge.

---

### B-02 · A token-gated audit endpoint sits in the public webroot `[CRITICAL — SECURITY]`
> **Status 3 Dec 2026 — DONE.** `public/live_audit.php` no longer exists, and `Phase0BlockersTest::test_public_live_audit_script_is_removed` now fails if it comes back. This was the most serious finding in v1.0 and it is closed.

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
> **Status 3 Dec 2026 — DONE for the schema tests.** `tests/Feature/SchemaMigrationsTest.php` and `Phase3To5SchemaTest.php` build the real schema with `RefreshDatabase`. Two later tests still fabricate tables they then assert on — `Phase1LifecycleTest` creates its own `invoices` table and `ObservabilityAndConcurrencyTest` creates `draft_docs`; see §14.1. The migration dry run is still absent from CI (`W-04`).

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
> **Status 3 Dec 2026 — DONE.** Five feature files now exist (`Phase0GateFeatureTest`, `RoutePermissionAuditTest`, `SchemaMigrationsTest`, `Phase3To5SchemaTest`, `TenantIsolationHttpTest`) and the suite runs 47 tests in 10.25 s. The harness is real; what it asserts is still thin (§14.1).

**Current:** `tests/Unit` only. No HTTP-level tests. No test asserts a status code, a redirect, a validation error, a rendered figure or a permission denial through the middleware stack.

**Why it is a blocker:** every UI-level claim in this report is unproven, and 148 of 157 routes have never been exercised by a test.

**Build:** create the feature test layer, a fixture factory set for the core entities (tenant, user, account, product, contact, invoice), and an in-memory test database. This is `W-05`.

**Acceptance:** at least one HTTP test per module hub, asserting 200 for an authorised actor and 403 for a denied one.

---

### B-05 · The permission middleware is applied to 9 of 157 routes `[HIGH]`
> **Status 3 Dec 2026 — OPEN, unchanged.** `grep -c EnforcePermission routes/web.php` still returns **9** and `can:` still returns **0** across 157 declarations. The 9 sit on the newer field-service, landed-cost and accounting routes; the screen routes added before them carry only `web`. `RoutePermissionAuditTest` passes anyway because it accepts `web` as a guard (§14.1).

**Current:** `routes/web.php` contains 157 route declarations; `EnforcePermission` appears 9 times; `can:` appears zero times. The middleware itself is now fail-closed, which is good — but it is simply not attached to most of the surface. `app/Http/Controllers/Admin` and the settings screens rely on controller-level role checks instead.

**Why it is a blocker:** §15-01 requires a permission matrix scoped by tenant, company, branch and action. Nine routes is not a matrix; it is a demo.

**Build:** attach the permission gate to every route group with an explicit permission name, and add the matrix test. This is `W-06`.

**Acceptance:** every route either carries an explicit permission or is on a short, documented public allowlist (login, health, assets). A test enumerates the route table and fails on any unclassified route.

---

## 5. Gap register — all 20 sections

Status legend: **0** = missing · **½** = implemented, no automated evidence · **✓** = verified by test. Only verified rows earn full points.

### §01 Scope & governance — 3.4 / 5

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

### §11 Additional modules — 2.9 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 11-01 | POS: shifts, cash reconciliation, returns, discounts, printing, payment methods, offline policy | ½ | `pos_shifts` and printing exist; shift close/cash reconciliation and returns are not tested. |
| 11-02 | Fixed assets: impairment, revaluation, transfer, disposal, depreciation books, GL reconciliation | ½ | Depreciation runs exist; impairment, revaluation, transfer and disposal are absent, and the depreciation run is not reconciled to the ledger by test. |
| 11-03 | Manufacturing: BOM versions, work orders, consumption, labour/overhead, scrap, WIP, variance | ½ | Tables exist, route has **no navigation entry**; no consumption or variance posting. |
| 11-04 | E-commerce: catalog, stock sync, order import, payment reconciliation, shipping, returns | ½ | `ecommerce_orders` exists; sync, import and reconciliation do not. |
| 11-05 | Document management, quality inspection, fleet, subscriptions/recurring billing | 0 | `attachments`, `subscriptions`, `plans` tables **do not exist**. No quality or fleet module. |

### §12 Architecture — 3.4 / 5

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

### §15 Security & privacy — 3.8 / 5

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

### §17 Testing & release gates — 2.8 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 17-01 | Unit coverage of financial logic | ½ | 25 files, 47 tests — but ten of them prove configuration or arithmetic, not behaviour (§14.1) |
| 17-02 | Golden cases with accountant-approved numbers | ½ | 5 of 12 (GC-01, 02, 03, 04, 11). |
| 17-03 | Integration tests for external submission | 0 | No accepted/rejected/timeout/duplicate simulation. |
| 17-04 | Non-functional: isolation, permissions, p95 < 2 s, backup/restore drill, accessibility | 0 | Only the unit isolation test exists. |
| 17-05 | Release gate automation, evidence bundle per release | 0 | No gate job, no evidence bundle, no sign-off sheet. |

### §18 Roadmap & staffing — 3.0 / 5

| Clause | Requirement | Status | What is missing |
|---|---|---|---|
| 18 | Phased plan with dependencies, effort, gates | ✓ (document) | `docs/PRD-002-spec-conformance.md` §8 defines phases and gates. It is not yet reflected in the traceability register, and no phase has been formally closed. |

### §19 Commercial, migration, handover — 2.6 / 5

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
> **Status 3 Dec 2026 — DONE.** `config/app.php:68` is `Asia/Amman` and `Phase0BlockersTest::test_operating_timezone_is_asia_amman` asserts it. Caveat: stored timestamps are still written by the application clock, so historic rows created under UTC are not migrated — that is a data task, not a code one, and belongs in `W-65`.

**Evidence as recorded in v1.0 — superseded by the status line above where the tree has moved:** `config/app.php:68` → `'timezone' => 'UTC'`. The layout header prints `date('Y-m-d')` from that clock. Every stored timestamp, every "today" default on a document date, and every report boundary is therefore computed seven hours away from the user (UTC+3 in summer, UTC+2 in winter — Jordan reinstated DST, so the offset is not constant).

**Consequence:** an invoice posted at 01:30 on the 1st of the month in Amman is dated and reported in the previous month. A period close run at the boundary can reject a legitimate document or accept one that belongs to the closed period. This is a **correctness** defect, not a cosmetic one.

**Build:**
1. Set the application timezone to `Asia/Amman` in `config/app.php`.
2. Store timestamps in a single consistent zone; convert only at the display boundary. Do not store local-time strings without a zone.
3. Make every "today" default, report range and period boundary use the configured zone, not the server clock.
4. Add a test that freezes the clock at 23:30 UTC and asserts a document dated 02:30 Amman lands on the Amman date and in the Amman month.

**Acceptance:** the header date equals the Amman date at any hour. A month-boundary posting test passes in both DST states.

**Test:** `operating_timezone_is_amman`, `month_boundary_posting_uses_amman_date`.

---

### CT-02 · Money is displayed at two decimals in 126 places and three in 84 `[01-04, 02-06]`
> **Status 3 Dec 2026 — PARTIAL.** A formatter now exists (`app/Services/Accounting/Money.php`, three decimals, fils arithmetic) and is called **60** times — but **126** `number_format(…, 2)` sites remain against 84 at three decimals. Half the screens still round to two. `W-03` is not closeable until the two-decimal count is zero.

**Evidence as recorded in v1.0 — superseded by the status line above where the tree has moved:** 126 occurrences of `number_format(…, 2)` and 83 of `number_format(…, 3)` across the application and views. The dashboard alone formats four money figures at 2 dp (`resources/views/erp/dashboard.blade.php`). The money value object's own header states that JOD has three decimals.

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
> **Status 3 Dec 2026 — OPEN (worse).** `#1F2E4A` appears **837** times (was 832). No tenant palette table is read by any view.

**Evidence:** `#1F2E4A` appears 832 times across 74 views. The layout builds a theme object where both `ssc.green` and `ssc.gold` default to `#1F2E4A`, so the "accent" colour can never differ from the primary. Tenant fields `primary_color` and `accent_color` exist and are read, but most views ignore them.

**Consequence:** the platform cannot be white-labelled, and a tenant who sets a light primary colour gets unreadable contrast on the dark header. The visual guide's theming requirement is not met.

**Build:** define one semantic palette (primary, accent, surface, text, danger, success, warning) resolved once per request from tenant settings with contrast-checked defaults, expose it to views, and replace literal hex values with the semantic tokens screen by screen. Enforce a minimum contrast ratio on tenant-supplied colours.

**Acceptance:** changing a tenant's primary colour changes every screen, including printed headers, with no literal hex left in module views.

**Test:** `tenant_theme_applies_across_views`, `low_contrast_tenant_colour_is_rejected`.

---

### CT-04 · The dashboard displays fabricated figures `[16-01, 17-05]`
> **Status 3 Dec 2026 — OPEN.** `resources/views/erp/dashboard.blade.php` still prints `number_format($totalSales, 2)` at line 69 and hard-codes `width: 78%`, `35%`, `52%` at lines 72, 82, 92. Fabricated fallbacks remain in `hotels.blade.php:53` (`?? 1250.00`), `fixed_assets.blade.php:32,38,44` (`?? 45000`, `?? 38000`) and the literal `12,500.00` at `fixed_assets.blade.php:96`.

**Evidence:** `resources/views/erp/dashboard.blade.php` contains a literal `12,500.00` for total expenses, and the bar widths are hard-coded at `78%`, `35%` and `52%` regardless of the data. The "purchases" bar is fed the same `$totalPayables` value shown in the payables card, so one number is presented as two different metrics.

**Consequence:** this is the single most damaging finding in the report for credibility. A dashboard that displays an invented expense figure and fixed bar widths will be caught in the first minute of a demo by anyone who checks one number against a report. It is also why §16-01 scores zero.

**Build:** remove every literal figure. Compute each metric from the ledger with an explicit definition, date range and source, expose the definition in the interface (tooltip or footnote), and link each card to the underlying transactions. If a metric cannot be computed yet, show "not configured" rather than a number.

**Acceptance:** zero literal money values and zero literal percentages in the dashboard template. Every displayed figure is reproducible from a report for the same date range.

**Test:** `dashboard_metrics_match_ledger_totals` (build fixtures, compare dashboard output to journal aggregates), `dashboard_template_has_no_literal_amounts`.

---

### CT-05 · Bilingual support is a label-swapper, not a language mode `[16-02, 01-04]`
> **Status 3 Dec 2026 — PARTIAL.** `lang/ar` and `lang/en` now hold three catalogues each (`accounting`, `messages`, `nav`) — a real start. But `grep -rn "__(" resources/views` returns **0**: no view is translated, 73 view files still carry hard-coded Arabic, and the switch is still a label-swapper.

**Evidence as recorded in v1.0 — superseded by the status line above where the tree has moved:** `resources/views/layouts/app.blade.php` hard-codes `<html lang="ar" dir="rtl">`. `config/app.php:81` reads `APP_LOCALE` with a default of `en`, and nothing uses it. A client-side dictionary translates roughly forty navigation labels — and only leaf anchors in the header, nav and sidebar. Page bodies, tables, form labels, validation messages, flash messages, printed invoices and PDF exports remain Arabic in English mode.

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
> **Status 3 Dec 2026 — OPEN.** 74 view files exist, controllers render 56 distinct view names; the seven orphan screens of Appendix C.3 are still unreachable from any navigation.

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
> **Status 3 Dec 2026 — PARTIAL, and the most misleading item in the tree.** `DocumentLifecycleService::TRANSITIONS` exists with `posted => [reversed]`, and `Phase1LifecycleTest` proves the map. But `grep -rn DocumentLifecycleService app resources routes` returns **the class file only** — nothing in the application ever calls `transition()`. The map is enforced nowhere, and the test fabricates the `invoices` table it writes to, so the screen can still move a posted invoice anywhere it likes. `W-08` is a wiring job, not a map job.

**Evidence as recorded in v1.0 — superseded by the status line above where the tree has moved:** `document_status` now exists and is written, but any status can be assigned to any document. There is no single allowed-transition table, no illegal-transition exception, and no test that `posted → approved` is refused.

**Consequence:** a posted document can be moved back to an approved or draft state, which destroys the meaning of "posted" and makes the audit trail a suggestion.

**Build:** one transition map per document type; a transition service that is the only writer of the column; an explicit exception type for illegal transitions; a test per document type that walks the graph and asserts every illegal edge throws.

**Acceptance:** `posted` is terminal except for `reversed`; no code path assigns the column outside the transition service.

**Test:** `lifecycle_transition_matrix` (parameterised over all document types).

---

### CT-08 · Posted documents are not immutable at the data layer `[02-02, 13-05]`
> **Status 3 Dec 2026 — PARTIAL.** Triggers `trg_je_immutable`, `trg_jel_no_update`, `trg_jel_no_delete` in `2026_11_29_100000_accounting_engine_core.php` protect journal rows on SQLite and MySQL. Invoices, vouchers, cheques and payroll runs have no equivalent guard, and no test asserts that an update to a posted document is rejected.

**Evidence as recorded in v1.0 — superseded by the status line above where the tree has moved:** no guard prevents an update to a posted invoice, voucher, journal entry or expense. Immutability exists only by convention in the services.

**Consequence:** a plausible future change silently rewrites history; reconciliation breaks with no error.

**Build:** enforce immutability where the platform permits (guarded model plus a data-level constraint or trigger-equivalent), and add a test that an update attempt on a posted row fails loudly. Corrections must go through a linked reversal that nets to zero.

**Acceptance:** the update attempt throws; GC-05 passes.

**Test:** `posted_document_update_is_refused`, `reversal_nets_to_zero`.

---

### CT-09 · A submission timeout is retried without reconciliation `[04-04]`
> **Status 3 Dec 2026 — OPEN.** `app/Console/Commands/ProcessJoFotaraOutbox.php` writes only `pending`, `sending`, `accepted`, `rejected`, `retry_scheduled`, `dead`; a timeout falls into `retry_scheduled` (line 48/55) and is resent after backoff with no reconciliation query. There is no `uncertain` state and no lookup before resend. This is the highest-risk open defect in the document: it can double-submit a tax invoice.

**Evidence:** `app/Console/Commands/ProcessJoFotaraOutbox.php` moves a timed-out submission to `retry_scheduled` and the relay resends it. There is no `uncertain` state and no reconciliation query before resend.

**Consequence:** the clause explicitly forbids assuming the government side is idempotent. A timeout means the submission **may already have been accepted**; resending can create a duplicate fiscal document, which is a legal problem, not a technical one.

**Build:** add `uncertain` to the state machine. A timed-out submission enters `uncertain`, is quarantined from the retry path, and is resolved by a reconciliation job that queries the official status by identifier before any resend. Only a confirmed non-receipt may return to `retry_scheduled`. Record the resolution and its evidence on the submission.

**Acceptance:** a simulated timeout never produces a second submission; the state is visible and resolvable by an operator.

**Test:** `timeout_enters_uncertain_and_never_resends_unreconciled` (part of GC-10).

---

### CT-10 · The audit log is mutable `[15-03]`
> **Status 3 Dec 2026 — PARTIAL.** `trg_audit_no_update` / `trg_audit_no_delete` are created by the same migration that creates `audit_logs`, so the table is append-only at the engine level on the two supported drivers. Nothing tests it, and an application path that writes through a connection without triggers (or a driver other than SQLite/MySQL as configured at lines 186–228) is unguarded. `AuditService::log` itself is sound: redaction, correlation id, before/after JSON.

**Evidence as recorded in v1.0 — superseded by the status line above where the tree has moved:** `audit_logs` is a normal table; the application has no guard preventing update or delete, and no test asserts append-only behaviour. Approvals, exports and privileged actions are not all logged.

**Build:** remove every update/delete path in code, add a guard at the data layer, log login, data change, approval, posting, reversal, export and privileged actions with actor, tenant, correlation ID and before/after values.

**Acceptance:** an update or delete attempt on an audit row fails; the required action list is covered by tests.

**Test:** `audit_log_is_append_only`, `privileged_actions_are_audited`.

---

### CT-11 · No correlation IDs, structured logs or health endpoint `[12-04]`
> **Status 3 Dec 2026 — PARTIAL.** `CorrelationIdMiddleware` is registered in `bootstrap/app.php`, `AuditService::correlationId()` propagates `X-Correlation-Id`, and `GET /api/v1/health` exists. Still missing: a structured log channel, a request-duration/backlog metric, and a health check that actually touches the database and the outbox backlog. Also: the whole `api/v1` group at `routes/web.php:200` is registered **without any middleware**, so the API is unauthenticated.

**Evidence as recorded in v1.0 — superseded by the status line above where the tree has moved:** nothing in the application emits a correlation ID, and failures surface only as a user-visible error page. Two health surfaces already exist, and both are corrections to the earlier reading of this defect: the framework liveness route `/up` is registered (`bootstrap/app.php:13`), and `ApiV1Controller::health` returns a static `{"status":"ok","service":…,"timestamp":…}`. Neither answers "is the system healthy" — a dead relay or a growing outbox backlog returns `ok` — so the gap is the four readiness signals, not the existence of an endpoint.

**Build:** assign a correlation ID per request, propagate it to every log line and to outbox records, emit structured log lines for posting, approval, submission and failure, and add an authenticated health endpoint reporting database connectivity, pending outbox depth, oldest pending age and last successful relay run.

**Acceptance:** one request can be traced end to end from its log lines; the health endpoint reports the four signals.

**Test:** `correlation_id_propagates_to_logs_and_outbox`, `health_reports_backlog_age`.

---

### CT-12 · No optimistic concurrency on drafts `[13-05, 14-02]`
> **Status 3 Dec 2026 — OPEN.** `OptimisticLockService` exists and is exercised only by `ObservabilityAndConcurrencyTest`, which creates its own `draft_docs` table. `grep -rn OptimisticLock app` finds the class and that test — no controller, no service, no view uses it. No `version` column is read on any draft write.

**Evidence as recorded in v1.0 — superseded by the status line above where the tree has moved:** no `version` column discipline; two users editing one draft silently overwrite each other.

**Build:** add a version column to editable documents, increment on write, reject a stale write with a 409 and a message that names the conflict, and surface it in the editor.

**Acceptance:** a stale save is refused and nothing is overwritten.

**Test:** `stale_draft_write_returns_conflict`.

---

### CT-13 · 148 routes have no declared permission `[15-01]`
> **Status 3 Dec 2026 — OPEN, unchanged.** 148 of 157 route declarations have no permission middleware; 0 use `can:`. See CT-17 for the runtime gate that is the only thing standing in the way.

**Evidence:** 157 route declarations, 9 with `EnforcePermission`, 0 with a gate. Controller-level role checks are inconsistent and incomplete.

**Build:** classify every route into a permission name or a documented public allowlist, attach the gate per group, and add a test that enumerates the route table and fails on any unclassified route.

**Acceptance:** the enumeration test is green and the allowlist has fewer than ten entries.

**Test:** `every_route_has_a_declared_permission`.

---

### CT-14 · The session cookie can travel over plain HTTP, and the first password rule is six characters `[15-02]`
> **Status 3 Dec 2026 — PARTIAL.** The setup wizard now requires `min:12` (`AuthController.php:50`), and `/setup` and `/login` are throttled (`throttle:5,1`). Still open: `config/session.php:50` `encrypt` defaults to false, `:172` `secure` reads `env("SESSION_SECURE_COOKIE")` with nothing set anywhere, and `.env.example` has no `SESSION_SECURE_COOKIE`, no `APP_TIMEZONE`, still `APP_DEBUG=true` and `DB_CONNECTION=sqlite`.

**Evidence as recorded in v1.0 — superseded by the status line above where the tree has moved:** `config/session.php:172` sets `'secure' => env('SESSION_SECURE_COOKIE')`, which is **unset in `.env.example`** and therefore `null` — the cookie is sent over HTTP as readily as HTTPS. `'encrypt' => env('SESSION_ENCRYPT', false)` (`:50`) leaves session payloads unencrypted at rest in the database session table. Nothing calls `URL::forceScheme('https')`, so generated URLs follow the request scheme. Separately, `AuthController::saveSetup` validates the first administrator password as `required|string|min:12|confirmed` — fixed since this defect was written; the remaining gap is complexity and a check against the username or e-mail. `/setup` and both `/login` routes are now throttled at `5,1`. What is still open is the cookie configuration described above.

**Consequence:** on any deployment that is not behind a TLS-terminating proxy that rewrites `X-Forwarded-Proto`, a session cookie is capturable on the wire, and the account that can do everything is protected by a six-character password. This is the single cheapest finding in the report to exploit and the cheapest to close.

**Build:** set `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true` and `SESSION_SAME_SITE=lax` in the production environment template; force the HTTPS scheme when the application is not on a loopback host; raise the setup password rule to a documented policy (minimum twelve characters, reject the username, e-mail local-part and a small common-password list) and reuse the same rule everywhere a password is set; add `throttle` to `/setup` and to the password-change route; add the idle and absolute session expiry that `15-02` requires.

**Acceptance:** a request over plain HTTP is redirected to HTTPS with `Strict-Transport-Security` set; the session cookie carries `Secure`, `HttpOnly` and `SameSite`; a password shorter than the policy is refused with a validation message in both languages; the sixth wrong OTP attempt is refused.

**Test:** `session_cookie_is_secure_and_httponly`, `password_policy_rejects_weak_input`, `setup_route_is_rate_limited`, `mfa_attempt_limit_enforced`.

---

### CT-15 · Reference columns have no foreign keys, and no composite tenant key exists `[13-05]`
> **Status 3 Dec 2026 — OPEN.** `foreign([` count is **0**; 104 loose `unsignedBigInteger` reference columns against 44 `foreignId`/43 `constrained`. No composite `(tenant_id, id)` key exists, so no child row can be constrained to its own tenant.

**Evidence:** 83 `unsignedBigInteger` columns across the migrations; 44 are `foreignId` and 43 of those call `constrained()`, which leaves roughly **39 integer reference columns with no referential constraint at all**. Not one composite `(tenant_id, id)` foreign key exists — the array form is used zero times. The migrations declare 131 indexes, so reads are indexed while integrity is not enforced.

**Consequence:** deletes orphan child rows silently, and `13-05`'s "tenant isolation at the data layer" rests entirely on every query remembering its `where tenant_id`. One forgotten clause in 125 methods of one controller is all it takes. A composite key makes cross-tenant linkage *impossible* rather than *unlikely*.

**Build:** enumerate every reference column and classify it (tenant, user, document, lookup); add the missing FKs with explicit delete behaviour; add composite tenant FKs on every tenant-owned child table; add a schema test that fails when a `_id` column has neither an FK nor a documented exception.

**Acceptance:** the schema test is green with an exception list under ten entries, and a delete of a parent row either fails or cascades by design.

**Test:** `every_reference_column_has_a_foreign_key`, `cross_tenant_child_row_is_rejected_by_the_database`.

---

### CT-16 · The schema cannot store the third decimal in 65 money columns `[02-06]`
> **Status 3 Dec 2026 — PARTIAL.** `2026_12_02_…_widen_money_columns_to_3dp.php` widens exactly three columns on `invoices` (`subtotal`, `tax_amount`, `total`). **65** money columns remain `decimal(15,2)`, so the third decimal is still truncated on purchase invoices, vouchers, cheques, payroll and the ledger-adjacent tables. The migration is forward-only with an empty `down()`.

**Evidence as recorded in v1.0 — superseded by the status line above where the tree has moved:** money is `decimal(15,2)` in 65 columns and `decimal(15,3)` in 52, with ten more columns at six other precisions — `decimal(5,2)`, `decimal(12,3)`, `decimal(19,3)`, `decimal(6,3)`, `decimal(8,4)`, `decimal(10,4)`, `decimal(12,4)`, `decimal(19,4)` and `decimal(12,6)`. The display inconsistency in `CT-02` (126 places at two decimals, 83 at three) is a symptom of this: half the columns are physically incapable of holding a third decimal.

**Consequence:** a JOD 0.001 unit cost or a 3-decimal tax fraction is **truncated at write time**, not at display time. Reconciling a 3-decimal report to a 2-decimal column cannot succeed, and no formatter change can repair it. This is the defect that makes "money precision" look like a cosmetic item when it is a schema item.

**Build:** one type for amounts (`decimal(15,3)`) and one for rates (`decimal(15,6)`); a widening migration with a documented backfill for the 65 columns; the single formatter from `CT-02` applied at the same time so the display and the storage agree; regenerate the golden-case numbers at three decimals.

**Acceptance:** a golden case with a 0.001 unit price round-trips through save, post and report without loss.

**Test:** `money_columns_are_three_decimal`, `golden_case_third_decimal_round_trips`.

---

### CT-17 · Module access denies nobody except cashiers `[15-01]`
> **Status 3 Dec 2026 — DONE.** `WatheeqAuthMiddleware` now calls `abort(403)` for every role when the module is not permitted, and `TenantIsolationHttpTest` asserts the missing-tenant/user case returns 403. Note that `definitions` and `invoicing` are still unconditionally allowed, so the gate is real but coarse; the per-action matrix is `B-05`.

**Evidence as recorded in v1.0 — superseded by the status line above where the tree has moved:** `app/Http/Middleware/WatheeqAuthMiddleware.php` maps URL prefixes to module keys, then evaluates: `if (!in_array($moduleKey, $userModules) && !in_array($moduleKey, ['definitions','invoicing'])) { if ($currentUser->role === 'cashier' && in_array($moduleKey, [...])) { return redirect(...); } }`. The outer condition detects a violation; the inner condition only acts when the user is a cashier. For every other role the body is empty, so the request proceeds. A user whose `enabled_modules` excludes `hr` still reaches `/hr`.

**Consequence:** this is worse than a missing gate, because it looks like one. `B-05` and `W-06` would otherwise attach permission middleware on top of a bypass that already returns `200`. Any demo of "role-based access" using a non-cashier account passes without proving anything.

**Build:** deny by default — remove the cashier special case so the violation always redirects with 403; drive the decision from the permission matrix rather than URL-prefix strings; keep one documented allowlist; parameterise a test over every role × every module.

**Acceptance:** for a user lacking a module permission, the module's `GET` route answers 403, for every role including `admin` where the matrix says so.

**Test:** `module_access_matrix_denies_by_default` (parameterised over roles × modules).

---

### CT-18 · Raw exception messages are printed into the user interface `[14-02, 15-02]`
> **Status 3 Dec 2026 — OPEN.** **20** `getMessage()` calls remain in `app/Http/Controllers` (all inside the five traits). No `ErrorSanitizer` class exists; `ErrorSanitizerTest` asserts that `new AccountingException('x')` has message `'x'`, which is a tautology and proves nothing about rendering.

**Evidence:** `ErpController` wraps every write in `catch (\Throwable $e)` and returns `back()->withErrors(['error' => 'خطأ أثناء ترحيل الفاتورة: ' . $e->getMessage()])` (lines 75-79, 92-96, and the same pattern in each of the nine write methods). `bootstrap/app.php`'s `withExceptions` block is empty, and **13 of the 14 controllers contain no `catch` block at all** — 22 `catch` sites exist in the application, every one of them in `ErpController`, 8 of which print `\Throwable`.

**Consequence:** a duplicate key, a missing column or a driver error prints the statement, table and column names to the user — schema disclosure — and on some paths a file and line. It also destroys the distinction between "the accountant made a mistake" and "the system is broken", which is exactly the signal an operations team needs during month-end.

**Build:** one exception renderer in `withExceptions`: domain exceptions map to 422 or 409 with a bilingual message, everything else is logged with the correlation ID from `CT-11` and rendered as a generic bilingual error page. Delete the `\Throwable` print. Assert that no response body contains a SQL fragment or a file path.

**Acceptance:** an induced database error produces a generic message, one log line with a correlation ID, and no internals in the HTML.

**Test:** `unexpected_error_does_not_leak_internals`.

---

### CT-19 · Every list screen loads its entire table `[17-04, 16-02]`
> **Status 3 Dec 2026 — OPEN.** `paginate(` appears **once** in the whole controller layer (`HasAccountingAndTaxActions`). Every other list screen loads its table and slices it in the view.

**Evidence:** exactly **one** `paginate(` call exists in the whole application (`ErpController:2482`). The other list screens — invoices, vouchers, products, journal lines, audit log, contacts, cheques — read full result sets and render them.

**Consequence:** performance degrades linearly with the customer's success. `17-04`'s p95 < 2 s cannot be met on a table of 100k invoice lines, and the current demo dataset hides it completely. This also makes the "works on my machine" demo structurally misleading.

**Build:** paginate every list with the page size in configuration; keep filters, sort and search in the query string so a page is linkable; add a composite index per filtered column; measure with a generated 100k-row dataset before claiming the budget.

**Acceptance:** every list route renders at most one page of rows and preserves its filters across pages.

**Test:** `list_screens_are_paginated` (enumerates list routes), plus the load assertion in `W-60`.

---

### CT-20 · There is no production environment template and no scheduler documentation `[12-04, 19-02]`
> **Status 3 Dec 2026 — PARTIAL.** `docs/operations/runbook.md` now documents the scheduler and the outbox relay, and `docs/security-manual.md` exists. Still missing: a production `.env` template with secure cookies, debug off, timezone and log channel; a documented backup/restore drill; and the queue/scheduler deployment contract.

**Evidence:** `.env.example` is the framework's stock file: the application name is still the default, `APP_DEBUG=true`, the connection is the default file database, `MAIL_MAILER=log`, `FILESYSTEM_DISK=local`, `SESSION_ENCRYPT=false`, and `SESSION_SECURE_COOKIE` is not set. Nothing in the repository documents the `schedule:run` cron entry that the JoFotara outbox depends on, or a queue worker.

**Consequence:** in any environment not hand-configured by the person who wrote the code, the outbox simply never runs — invoices are silently never submitted — and the first production install boots in debug mode against a file database. This belongs to `CT-11`'s health signal and `W-64`'s runbook, but it is a defect in the repository today.

**Build:** a production environment template with debug off, secure cookies on, explicit database and storage paths; a runbook naming the two cron entries and the worker; a readiness signal that fails when the relay has not completed a run within two intervals.

**Acceptance:** a clean install following only the runbook has debug off, secure cookies, and a relay that runs unattended.

**Test:** `production_config_disables_debug_and_forces_secure_cookies`, `relay_readiness_fails_without_a_recent_run`.

---

**On this block of items.** `CT-15` through `CT-21` were added after the first version of this report, when it was checked against the file inventory rather than against the specification alone. They share a shape: each is invisible to a unit test, invisible in a demo, and found only by counting something across the whole tree. That is precisely the class of defect that produced the original 59%, so they are listed as defects rather than as observations.

---

### CT-21 · One controller holds two thirds of the request surface `[12-01]`
> **Status 3 Dec 2026 — PARTIAL.** `ErpController` is now 13 lines and the request surface lives in five traits — a genuine structural fix. But the split fails its own acceptance: `HasAccountingAndTaxActions` is **1,077 lines**, `HasProcurementAndOperationsActions` **995**, against the 600-line criterion, and the traits are still one class-worth of coupling with no module boundary.

**Evidence as recorded in v1.0 — superseded by the status line above where the tree has moved:** `app/Http/Controllers/ErpController.php` is 2,834 lines with **125 of the 188 public methods** in the application; the other 13 controllers hold 63 between them. Every module change lands in that one file.

**Consequence:** `§12-01` claims a modular structure, but module boundaries exist only as directories. Every work order in Phases 1-4 will edit the same file, which means merge collisions for any team larger than one, and a 2,834-line class that nobody can review honestly. It also concentrates the `CT-17` bypass risk: 125 methods, one middleware.

**Build:** split by module behind the existing route names — invoices, inventory, HR, POS, hotels, definitions, banking — one controller per module, no behaviour change, one commit per extraction so the suite proves each step. Do it before Phase 1, otherwise the split has to happen after the behaviour changes and both become unverifiable.

**Acceptance:** no controller exceeds 600 lines; every route name and URL is unchanged; the suite is green after each extraction with no test edited.

**Test:** no new behaviour test — the existing suite must stay green; add a size ceiling to the boundary check in `W-63`.

---

## 7. Work orders

Effort is developer-days for an engineer already familiar with the codebase. The test is written in the same commit as the behaviour.

### Phase 0 — Stabilise and make the evidence real (≈ 20 d)

#### W-01 · Commit the current fixes and make the pipeline report the truth · `B-01` · 0.5 d
> **Status 3 Dec 2026 — DONE.** Tree clean, `live_audit.php` gone, suite runs 47 tests. The pipeline half (fresh-clone proof) is `W-61`.

Delete `public/live_audit.php`, commit the middleware, lifecycle service, schedule and migration, confirm the pipeline executes 47 tests. Acceptance: a fresh clone passes with no local files.

#### W-02 · Operating timezone · `CT-01`, `01-04` · 0.5 d
> **Status 3 Dec 2026 — DONE.** `Asia/Amman` configured and asserted. Historic UTC rows are not migrated (`W-65`).

Configure `Asia/Amman`, route every "today" and report boundary through it, and add the month-boundary test.

#### W-03 · Money precision · `CT-02`, `02-06` · 3 d
> **Status 3 Dec 2026 — PARTIAL.** `Money` exists and is used 60 times; 126 two-decimal sites remain. Acceptance ("zero mixed-scale renders") is not met.

One formatter, 126 call sites classified, a pipeline check against mixed scale, rounding policy documented. Acceptance: JOD always renders three decimals in interface, print and export.

#### W-04 · Real-schema verification · `B-03`, `12-03` · 2 d
> **Status 3 Dec 2026 — PARTIAL.** Real-schema tests exist and pass against migrations. Missing: the migration dry run in CI, and the two tests that still create their own tables (§14.1).

A test that migrates an empty database and asserts the lifecycle column, type, default and index; a migration dry run added to the pipeline; the unit test's fabricated schema trimmed so it can no longer mask a broken migration.

#### W-05 · Feature test harness · `B-04`, `17-01` · 5 d
> **Status 3 Dec 2026 — DONE.** Feature layer with in-memory SQLite, five feature files, HTTP assertions available.

The feature layer, an in-memory database, fixture factories for tenant, user, account, product, contact and invoice, and the ability to build the whole schema from migrations inside a test.

#### W-06 · Permission matrix on every route · `B-05`, `CT-13`, `15-01` · 6 d
> **Status 3 Dec 2026 — OPEN.** 9 of 157 routes gated, 0 `can:`, permissions screen still a stub, no route-enumeration test that would fail on an ungated route.

Permission names per module and action, gate attached per group, public allowlist, the route-enumeration test, and the permissions screen turned from a stub into a working matrix editor.

#### W-07 · Traceability register · `01-02`, `17-05` · 3 d
> **Status 3 Dec 2026 — PARTIAL.** `docs/traceability.md` exists with **13 rows** of the ~100 the register needs. It is at the repository root, not under `watheeq/docs/`.

One hundred rows: clause, requirement, status, test name, evidence link, owner. This becomes the only number anyone is allowed to quote. Template in §12.

### Phase 1 — Financial core and evidence (≈ 52 d)

#### W-08 · Lifecycle state machine · `CT-07`, `02-02` · 3 d
> **Status 3 Dec 2026 — PARTIAL.** Map and test exist; `DocumentLifecycleService` has **no caller**. Wiring it into every status write is the whole job and none of it is done (see CT-07).

Transition map per document type, single writer, illegal-transition exception, parameterised matrix test. `posted` terminal except `reversed`.

#### W-09 · Posted immutability · `CT-08`, `02-02` · 2 d
> **Status 3 Dec 2026 — PARTIAL.** Journal entries and lines are trigger-protected; invoices, vouchers, cheques and payroll are not, and there is no refusal test.

Data-level guard plus refusal test, reversal path that nets to zero (GC-05).

#### W-10 · Approval thresholds and maker-checker · `14-03` · 4 d
> **Status 3 Dec 2026 — OPEN.** `ApprovalService` exists but nothing calls it; `ApprovalThresholdTest` asserts configuration values rather than an approval happening. Maker ≠ checker is not enforced anywhere.

Threshold rules by amount, discount percentage, credit overrun and stock variance; maker ≠ checker enforced; approval invalidated when a material field changes, returning the document to draft; approval evidence in the audit log.

*Test:* `approval_threshold_triggers`, `maker_cannot_approve_own_document`, `material_edit_invalidates_approval`.

#### W-11 · Fiscal periods: close, reopen, guard · `02-04` · 4 d
> **Status 3 Dec 2026 — PARTIAL.** `PeriodGuard::assertOpen` is called from `JournalService`, `PostingService`, `ChequeService` and `PayrollService`; there is no close/reopen workflow, no sub-period grain, and `fiscal_periods` is still unread.

Wire the existing `fiscal_periods` table — it currently has zero code references. Close and reopen with a mandatory reason and an audit row. The period guard must read periods, not just fiscal years, so a sub-period lock is enforceable.

*Test:* `posting_into_closed_period_is_refused` (extends GC-04), `reopen_requires_reason`.

#### W-12 · Year-end closing · `02-04` · 5 d
> **Status 3 Dec 2026 — OPEN.** `YearEndCloseService` has no caller and no test through the app.

Retained earnings carry-forward, opening balances for the new year, controlled reopening, comparative periods. *Test:* `year_end_carries_profit_to_retained_earnings`, `comparative_period_ties_to_closed_year`.

#### W-13 · Recurring, accrual and prepayment templates · `02-04` · 4 d
> **Status 3 Dec 2026 — OPEN.** No recurring, accrual or prepayment template exists.

Scheduled templates that are resumable and idempotent (`P-2`): a run missed by the scheduler must catch up exactly once. *Test:* `recurring_template_runs_once_per_period`, `missed_schedule_catches_up_without_duplicate`.

#### W-14 · Subledger depth · `02-03` · 5 d
> **Status 3 Dec 2026 — OPEN.** No subledger control accounts are reconciled; AR/AP control tie is not computed.

Allocation against specific invoices, partial payments, advances, installments, write-off with approval. *Test:* `partial_payment_allocates_to_named_invoice`, `write_off_requires_approval` (GC-06).

#### W-15 · Aging and credit control · `02-03`, `05-03` · 3 d
> **Status 3 Dec 2026 — OPEN.** `AgingAndCreditService` has no caller; `GoldenCasesCompletionTest` calls `bucket()` directly with two hard-coded dates.

Buckets current / 30 / 60 / 90 / 90+, computed from due dates and cleared amounts; credit limit hard and soft blocks applied at order and invoice; overdue block; payment-term enforcement. *Test:* `aging_buckets_are_exact`, `credit_limit_blocks_invoice`.

#### W-16 · Report set with export and drill-down · `02-05` · 6 d
> **Status 3 Dec 2026 — OPEN.** `ReportsController` renders screens; there is no export, no drill-down, no parameterised report set.

General ledger, subsidiary ledger, trial balance, income statement, statement of financial position, cash-flow statement, budget comparison, cost-centre report, project profitability. Each: date range, comparison period, export, and drill-down to the posting that produced the figure. *Test:* one per report asserting totals equal the journal aggregate for the same range.

#### W-17 · Tax rule snapshot per document · `03-05`, `03-02` · 3 d
> **Status 3 Dec 2026 — OPEN.** `tax_snapshots` table exists with **0** application references; tax is recomputed at print time, so a rate change rewrites history.

Persist the rule version, rate and base used on every issued line, so a historical invoice can be re-explained after a rate change. *Test:* `historical_invoice_explains_itself_after_rate_change`.

#### W-18 · Tax categories · `03-01` · 2 d
> **Status 3 Dec 2026 — OPEN.** `TaxEngineService` (the effective-dated lookup the v1.0 baseline praised) has **no caller** — §03-01 is data-layer only.

Zero-rated, exempt and out-of-scope as distinct categories, with different posting accounts and different declaration lines. *Test:* `zero_rated_and_exempt_post_differently`.

#### W-19 · Input tax recoverability · `03-03` · 2 d
> **Status 3 Dec 2026 — OPEN.** No input-tax recoverability split.

Recoverable flag, non-recoverable allocation to expense or asset cost, import and customs evidence attachment. *Test:* `non_recoverable_input_tax_capitalises_into_cost`.

#### W-20 · Tax registers, draft returns, withholding · `03-04` · 3 d
> **Status 3 Dec 2026 — OPEN.** No tax register, draft return or withholding path.

Period-configurable registers, a draft return generated from postings, withholding, deductible and non-deductible expense reports, and an export bundle an accountant can file from. *Test:* `draft_return_ties_to_tax_transactions`.

#### W-21 · Reconciliation assertions · `02 acceptance`, `07 acceptance` · 2 d
> **Status 3 Dec 2026 — OPEN.** No reconciliation assertion between subledger and control account.

AR subledger equals the GL control account; inventory value equals the GL inventory account; after every scenario, not only the golden path. *Test:* `ar_control_ties_after_every_scenario`.

#### W-22 · HTTP-level tenant isolation suite · `15 acceptance`, `P-5` · 3 d
> **Status 3 Dec 2026 — PARTIAL.** `TenantIsolationHttpTest` proves the 403 path for missing context. There is no suite that attempts cross-tenant reads/writes through every module.

Two tenants, every list, detail, report and export route, asserting 403 or an empty result — never another tenant's row. This is the executable form of the row-security adaptation. *Test:* `tenant_b_cannot_reach_tenant_a` (parameterised over the route table).

### Phase 2 — Compliance and supply chain (≈ 46 d)

#### W-23 · `uncertain` state and reconciliation before resend · `CT-09`, `04-04` · 4 d
> **Status 3 Dec 2026 — OPEN.** No `uncertain` state, no reconciliation lookup before resend (CT-09). Highest-risk item in the report.

Add the state, quarantine timed-out submissions, resolve by status query before any resend, resolve only to `retry_scheduled` on confirmed non-receipt, record the resolution evidence. *Test:* `timeout_enters_uncertain_and_never_resends_unreconciled` (GC-10).

#### W-24 · Duplicate-submission key · `04-04` · 2 d
> **Status 3 Dec 2026 — OPEN.** `grep -n "idempotency" app/Console/Commands/ProcessJoFotaraOutbox.php` returns nothing: the relay sends whatever is pending, with no submission key, so a retried request can create a second tax invoice at the portal.

One unique submission key per invoice version; a replayed request must not create a second submission. *Test:* `replay_creates_no_second_submission`.

#### W-25 · Immutable submission archive · `04-03` · 3 d
> **Status 3 Dec 2026 — OPEN.** No submission archive; `einvoice_submissions` is not even created.

Payload, hash, response, timestamps, attempt count, official identifier and QR stored separately from the outbox work queue, never mutated after the terminal state. *Test:* `archive_is_immutable_after_terminal_state`.

#### W-26 · Schema validation and versioned mapper · `04-02` · 2 d
> **Status 3 Dec 2026 — OPEN.** No schema validation or versioned mapper for the portal payload.

Validate against the current official schema before submission; fail to an operator queue, not to a retry; version the mapper so a schema change is a configuration change, not a rewrite. *Test:* `invalid_payload_never_reaches_submission`.

#### W-27 · E-invoice reconciliation view and alerts · `04-05` · 4 d
> **Status 3 Dec 2026 — OPEN.** No reconciliation view, no alert on `dead` items.

Issued versus submitted, unsent ageing, rejected and uncertain queues, approved returns. Rejected invoices must raise a visible alert on the dashboard and a count on the health endpoint. *Test:* `rejected_invoice_raises_alert`, `unsent_age_is_reported`.

#### W-28 · Three-way matching with tolerances · `06-02` · 4 d
> **Status 3 Dec 2026 — OPEN.** `ThreeWayMatchService` has no caller; matching is not enforced before a purchase invoice posts.

Order, receipt and invoice matched with configurable quantity and price tolerances; exceptions routed to approval; a matched invoice cannot post twice. *Test:* `tolerance_exceeded_requires_approval`, `matched_invoice_posts_once`.

#### W-29 · Requisition, RFQ and supplier comparison · `06-01` · 5 d
> **Status 3 Dec 2026 — PARTIAL.** Tables `purchase_requisitions`, `rfqs`, `supplier_quotes` were created in `create_procurement_hr_saas_tables` — and **all three have 0 application references**. No comparison screen, no conversion path.

Three tables (`purchase_requisitions`, `rfqs`, `supplier_quotes`) plus the chain to an approved order, with quoted-versus-ordered comparison. *Test:* `requisition_to_order_chain_is_traceable`.

#### W-30 · Duplicate supplier invoice and returns · `06-02`, `06-04` · 3 d
> **Status 3 Dec 2026 — OPEN.** No duplicate-invoice detection, no purchase return flow.

Detect supplier + reference duplicates before posting; supplier returns and debit notes that reverse the correct cost and tax lines. *Test:* `duplicate_supplier_reference_is_refused`, `supplier_return_reverses_cost_and_tax`.

#### W-31 · Landed cost allocation and late adjustment · `06-03` · 3 d
> **Status 3 Dec 2026 — PARTIAL.** `LandedCostController` exists (2 methods) and posts; late adjustment and reallocation are absent.

Allocation by value, quantity or weight; freight, insurance, duty, brokerage and non-recoverable tax; late cost adjustments that revalue stock and post the difference. Also add the module to navigation (`CT-06`). *Test:* `landed_cost_allocates_by_weight`, `late_cost_adjustment_revalues_stock`.

#### W-32 · Serial and batch tracking · `07-01` · 5 d
> **Status 3 Dec 2026 — PARTIAL.** `batches` and `serial_numbers` tables exist; both have 0 application references. No batch/serial capture on receipt or issue.

Wire `serial_numbers` (currently zero code references) and add `batches` with expiry and warranty; prevent duplicate assignment; block the sale of an expired batch. *Test:* `serial_cannot_be_assigned_twice`, `expired_batch_cannot_be_sold`.

#### W-33 · Concurrency proof for reservations · `07-05` · 3 d
> **Status 3 Dec 2026 — OPEN.** No concurrency proof for reservation; `GoldenCasesCompletionTest` simulates stock with a local variable.

Atomic availability update inside one transaction with a row-level guard; two simultaneous requests for one unit, exactly one succeeds, stock never negative. *Test:* `concurrent_reservation_has_exactly_one_winner` (GC-12).

#### W-34 · Negative stock, variance approval, stock aging · `07-03`, `07-04` · 3 d
> **Status 3 Dec 2026 — OPEN.** No negative-stock policy, variance approval or stock aging.

Negative stock blocked by default with a reviewed exception; blind counts with variance approval; aging, slow-moving and reorder reports; bin locations. *Test:* `negative_stock_is_blocked`, `count_variance_requires_approval`.

#### W-35 · Inventory reconciled to the ledger on a schedule · `07 acceptance` · 2 d
> **Status 3 Dec 2026 — OPEN.** No scheduled inventory-to-ledger reconciliation.

Quantity **and** value, computed from movements and compared to the GL, with a report and an alert on drift. *Test:* `inventory_value_ties_to_gl` (GC-09).

### Phase 3 — Revenue, treasury and contracts (≈ 48 d)

#### W-36 · Quote-to-cash lineage · `05-02` · 7 d
> **Status 3 Dec 2026 — OPEN.** No quote → order → delivery → invoice lineage; `ApiV1Controller` exposes quotations and sales orders as read-only lists.

Quote → order → delivery → invoice → payment → return, with versioning, validity and approval; every invoice carries its order lineage and the chain is queryable in both directions. *Test:* `invoice_traces_to_its_order` (parameterised over the chain).

#### W-37 · Commercial controls · `05-03` · 4 d
> **Status 3 Dec 2026 — OPEN.** No credit limit enforcement, no price-floor or discount control beyond a config table.

Minimum-margin approval, discount thresholds, credit check at order **and** invoice, salesperson versus accounting permission separation. *Test:* `margin_floor_requires_approval`, `salesperson_cannot_post`.

#### W-38 · CRM depth and navigation · `05-01` · 4 d
> **Status 3 Dec 2026 — OPEN.** CRM has 2 controller methods; the CRM screens are still not linked from navigation (CT-06).

Pipeline stages, activities, follow-ups, forecast, segmentation, consent-aware marketing; add the module to navigation. *Test:* `crm_pipeline_moves_through_stages`.

#### W-39 · Commissions and recurring contracts · `05-02` · 2 d
> **Status 3 Dec 2026 — OPEN.** `contracts` table exists with **0** references; no commissions, no recurring billing.

Commission calculation from collected revenue, not invoiced revenue; recurring contract billing through the resumable scheduler. *Test:* `commission_uses_collected_amount`.

#### W-40 · Bank accounts, statement import, reconciliation · `08-01` · 5 d
> **Status 3 Dec 2026 — PARTIAL.** `bank_accounts` and `batches` were created, and `BankingController` exists — but `bank_accounts` has **0** application references and there is no statement import or reconciliation screen.

`bank_accounts` table (currently missing), statement import with duplicate-line detection, matching against postings, an auditable reconciliation that cannot be completed with an unexplained difference. *Test:* `import_is_idempotent`, `reconciliation_requires_zero_difference`.

#### W-41 · Cheque depth · `08-02` · 3 d
> **Status 3 Dec 2026 — PARTIAL.** `ChequeService` is wired (1 caller) with a movement log and a state machine; post-dated handling, endorsement and bounce accounting are not evidenced by a test.

Endorsement, custody history per holder, maturity alerts surfaced on the dashboard, and an accountant-approved posting rule per transition. *Test:* `cheque_bounce_reverses_collection` (GC-07), `cheque_custody_history_is_complete`.

#### W-42 · Collections · `08-03` · 3 d
> **Status 3 Dec 2026 — OPEN.** No collections workflow, no dunning.

Promised-payment dates, collection assignment, overdue reminders, disputed balances, installments. *Test:* `promise_to_pay_is_tracked_and_reminded`.

#### W-43 · Cash-flow forecast · `08-04` · 3 d
> **Status 3 Dec 2026 — OPEN.** No cash-flow forecast.

Expected receipts, supplier payments, payroll, taxes and commitments, with uncleared cheques held separately from actual cash. *Test:* `forecast_excludes_uncleared_cheques`.

#### W-44 · API surface and contract discipline · `14-01`, `14-02` · 10 d
> **Status 3 Dec 2026 — PARTIAL.** `api/v1` exists with 9 read endpoints plus `openapi.json` — but the group has **no middleware at all**, so the API is unauthenticated and every response is tenant-leaking until that is fixed.

Versioned endpoints for companies, customers, suppliers, products, accounts, journals, reports, tax, sales, purchases, inventory, banking, projects, payroll, e-invoicing, analytics and audit. Validation, pagination, filtering, sorting, structured errors, correlation ID, tenant scoping, scoped credentials. *Test:* `api_contract_suite` — unauthorised access, tenant isolation, stale version, duplicate request.

#### W-45 · Action endpoints and idempotency · `14-02` · 2 d
> **Status 3 Dec 2026 — OPEN.** No write/action endpoints, no idempotency keys.

Submit / approve / post / reverse / cancel as explicit actions that share the lifecycle service from `W-08`; idempotency key on every mutating call. *Test:* `action_endpoint_replays_safely`.

#### W-46 · Signed webhooks · `14-04` · 2 d
> **Status 3 Dec 2026 — OPEN.** No signed webhooks.

Signing, retry with backoff, mapping versions, delivery log and a reconciliation view. *Test:* `unsigned_webhook_is_rejected`, `webhook_retries_then_dead_letters`.

### Phase 4 — Modules that exist but do not behave (≈ 56 d)

#### W-47 · Payroll rules wiring and lifecycle · `09-02`, `09-03` · 8 d
> **Status 3 Dec 2026 — PARTIAL.** `PayrollService` is wired (1 caller) and posts with `PeriodGuard` and an audit row; `payroll_rules` has **0** references, so statutory values are still hard-coded.

`payroll_rules` has zero code references; statutory payroll is therefore not driven by the rules table. Read contribution bases, caps, exemptions, employer and employee shares and income-tax bands from it, with effective dates. Then the lifecycle: draft → validate → approve → payslip → payment export → posting, with duplicate-run prevention and blocked unauthorised salary changes.

*Test:* `payroll_reads_rules_table` (GC-08), `payroll_run_cannot_be_duplicated`.

#### W-48 · Contracts and attendance depth · `09-01`, `09-04` · 4 d
> **Status 3 Dec 2026 — PARTIAL.** HR screens and an HR trait exist; `contracts` is unread, attendance/shift depth is absent.

Add `contracts` (currently only a UI tab), with start/end, salary basis, renewal alerts and document attachment. Attendance: duplicate punches, shift definition, holidays, missing punches, approved corrections, and restricted access to employee data.

*Test:* `contract_expiry_raises_alert`, `duplicate_punch_is_rejected`.

#### W-49 · Project accounting from the ledger · `10-02`, `10-03` · 9 d
> **Status 3 Dec 2026 — OPEN.** `project_costs` has **0** references; project margin is not computed from postings.

`project_costs` has zero code references. Roll up actual cost from ledger postings, track committed cost from open orders, compare to budget, compute margin from postings only, and add timesheets, material requests, subcontractors, change orders and handover documents. Progress billing, retention, advances, work in progress and revenue recognition per the approved policy.

*Test:* `project_margin_is_derived_from_postings` (GC-style), `progress_billing_respects_retention`.

#### W-50 · BOQ versioning and field service · `10-01`, `10-04` · 3 d
> **Status 3 Dec 2026 — OPEN.** No BOQ versioning; field service has 3 methods and no scheduling.

BOQ version history, supplier quotations per line, bid deadlines, tender guarantees, approval; field service checklists, customer signature, warranty, SLA tracking and dispatch. Add both modules to navigation (`CT-06`).

*Test:* `boq_version_is_immutable_after_award`, `field_service_sla_breach_is_flagged`.

#### W-51 · POS shift reconciliation and returns · `11-01` · 4 d
> **Status 3 Dec 2026 — PARTIAL.** POS controller has 12 methods and screens; no shift reconciliation, no returns path.

Cashier shift open/close with expected versus counted cash, variance requiring approval, returns against the original receipt, discount authorisation, payment-method split, and an offline policy that states what happens to an unsynced sale.

*Test:* `shift_close_variance_requires_approval`, `pos_return_refuses_unknown_receipt`.

#### W-52 · Fixed-asset lifecycle · `11-02` · 4 d
> **Status 3 Dec 2026 — PARTIAL.** Fixed-asset screens exist but display fabricated figures (`?? 45000`, `?? 38000`, literal `12,500.00`); no depreciation run, no disposal.

Impairment, revaluation, transfer between cost centres, disposal with gain/loss, multiple depreciation books, and reconciliation of accumulated depreciation to the ledger.

*Test:* `disposal_posts_gain_or_loss`, `accumulated_depreciation_ties_to_gl`.

#### W-53 · Manufacturing consumption and variance · `11-03` · 5 d
> **Status 3 Dec 2026 — PARTIAL.** `ManufacturingController` has 2 methods; consumption and variance are not posted through the ledger.

BOM versions, work orders, material consumption, labour and overhead absorption, scrap, work in progress, finished-goods receipt and production variance posting. Add the module to navigation.

*Test:* `work_order_posts_consumption_and_variance`.

#### W-54 · E-commerce order import · `11-04` · 4 d
> **Status 3 Dec 2026 — PARTIAL.** One e-commerce test and an import path exist; no idempotent order import, no stock reservation from orders.

Catalog and stock sync, order import with duplicate prevention, payment reconciliation, shipping and returns. Every import failure is logged with the payload and a reason.

*Test:* `duplicate_web_order_is_ignored`, `failed_import_is_logged_with_reason`.

#### W-55 · Attachments, quality, fleet, subscriptions · `11-05`, `19-01` · 5 d
> **Status 3 Dec 2026 — PARTIAL.** `attachments`, `plans`, `subscriptions` tables were created; **all three have 0 application references**. Quality and fleet are absent.

`attachments` with type/size quotas and retention (`P-6`), quality inspection records, fleet expenses, and `plans` + `subscriptions` + recurring billing.

*Test:* `attachment_over_quota_is_refused`, `subscription_renews_once_per_period`.

#### W-56 · Dashboard rebuilt on real metrics · `CT-04`, `16-01` · 3 d
> **Status 3 Dec 2026 — OPEN.** Dashboard still fabricated (CT-04).

Sales, gross profit, net profit, receivables, payables, cash, inventory value, monthly sales trend as a real chart, project profitability, cheque maturities, tax exceptions and rejected invoices. Every figure names its definition and range and drills to transactions.

*Test:* `dashboard_metrics_match_ledger_totals`, `dashboard_template_has_no_literal_amounts`.

#### W-57 · Server-side bilingual operation · `CT-05`, `16-02` · 4 d
> **Status 3 Dec 2026 — OPEN, one step closer.** `lang/ar` and `lang/en` catalogues now exist (6 files) but no view calls `__()`; the language switch still swaps labels client-side.

Locale resolution per request, server-side `lang`/`dir`, translation resources for all user-facing strings, locale-aware print and export, keyboard navigation, global search, saved filters and configurable columns.

*Test:* `english_render_has_no_arabic`, `print_template_follows_locale`.

#### W-58 · AI control set · `16-03`, `16-04` · 3 d
> **Status 3 Dec 2026 — PARTIAL.** An AI path and one test exist; the control set (prompt isolation, cost cap, audit of AI actions) is absent.

Read-only scoped tools, citations to the underlying records, forecasts labelled as forecasts, no unrestricted query surface, no autonomous posting/payment/approval, human confirmation, prompt-injection defence, sensitive-data redaction, and a tenant-isolation test for the assistant.

*Test:* `assistant_cannot_write`, `assistant_cannot_read_other_tenant`, `assistant_cites_its_sources`.

### Phase 5 — Hardening, gates and handover (≈ 25 d)

#### W-59 · Golden cases 06–12 · `17-02` · 5 d
> **Status 3 Dec 2026 — PARTIAL.** `GoldenCasesCompletionTest` adds GC-06…GC-10 and GC-12 — but four of them assert arithmetic on constants rather than through the app, and `test_gc10_and_gc12` merges two cases and asserts that an array contains its own members. Under §2.1 these score **0**, not ½.

The seven missing cases from §9. Each is one test whose name carries its clause, with accountant-approved numbers.

#### W-60 · Non-functional suite · `17-04` · 6 d
> **Status 3 Dec 2026 — OPEN.** No N+1, load, or large-tenant suite; only 1 screen is paginated.

Load to p95 < 2 s under the agreed pilot volume, backup and restore drill with a verified restore, accessibility pass, Arabic/English render check, and a vulnerability scan with zero open critical or high findings.

#### W-61 · Release gate automation · `17-05` · 3 d
> **Status 3 Dec 2026 — OPEN.** `.github/workflows/ci.yml` installs, lints with `php -l`, and runs `php artisan test`. No migration dry run, no route-permission gate, no coverage floor, no artefact retention.

A pipeline job that fails when any critical test fails or any critical/high defect is open, and produces an evidence bundle per release: test report, coverage of the 100 clauses, golden-case sheet, known-issues list, sign-off block.

#### W-62 · Observability · `CT-11`, `12-04` · 2 d
> **Status 3 Dec 2026 — PARTIAL.** Correlation ids and a health route exist (CT-11); no structured logging, metrics or backlog alerting.

Correlation IDs, structured logs, health endpoint with database connectivity, outbox depth, oldest pending age and last successful relay run; error monitoring hook.

#### W-63 · Module boundary check · `12-02` · 1 d
> **Status 3 Dec 2026 — OPEN.** No module boundary check; the five traits share one class scope.

A pipeline check that fails when ledger rows are written outside the accounting service layer.

#### W-64 · Documentation set · `19-04` · 6 d
> **Status 3 Dec 2026 — PARTIAL.** `docs/adr/ADR-001-platform.md`, `docs/traceability.md`, `docs/operations/runbook.md`, `docs/security-manual.md` and `docs/handover/acceptance-signoff.md` exist — but the sign-off is unsigned, the ADR is 8 lines, and none of them is referenced from the report or the pipeline.

BRD, SRS, accounting posting manual, Jordan tax manual, permissions matrix, workflow manual, API specification, ERD, data dictionary, test plan and evidence index, security manual, deployment runbook, support severity levels.

#### W-65 · Migration rehearsal and retention · `19-02`, `19-03` · 2 d
> **Status 3 Dec 2026 — OPEN.** No migration rehearsal, no retention policy, no UTC→Amman data migration.

Chart of accounts, customers, suppliers, products, opening balances, open invoices, stock quantity and value, cheques — with duplicate detection, control totals and a written rollback.

### Phase 6 — Surfaces the specification never named (≈ 16 d)

These work orders exist because Appendix C found them, not because a clause demanded them. They are real, routed, user-facing modules with no permission, no test and no bilingual label. They are ranked last because no clause pays for them, but they are **in the system the user actually sees**, so they cannot be silently omitted from a report that claims to cover the system. If the decision is to cut them, cut them explicitly in `N-01` and delete the routes — do not leave them half-alive.

#### W-66 · Hotels and hospitality · `no clause — existing module` · 4 d
> **Status 3 Dec 2026 — PARTIAL.** `hotel_rooms`, `hotel_bookings`, `hotel_guests` and hotel screens exist; revenue figures are fabricated (`?? 1250.00`) and night/occupancy accounting is not posted.

`routes/web.php:103-106`, `ErpController::hotels` / `hotelGuests`, `resources/views/erp/hotels.blade.php` and `hotels/guests.blade.php`. Room occupancy, booking, check-in/out and the guest ledger exist as screens. Missing: posting a guest invoice to the ledger, occupancy and revenue reports, and any test. The room/booking tables are not in the 84-table inventory under names this report could verify, so the first task is a schema audit of what the screens actually read.

#### W-67 · POS surface · `11-01` · 4 d
> **Status 3 Dec 2026 — PARTIAL.** POS screens and 12 methods exist; shift close and returns are absent (W-51).

Six screens have routes and no test: `erp.pos.tables`, `erp.pos.campaigns`, `erp.pos.shifts` (open/close), `erp.pos.options`, `erp.pos.reports`, plus `erp.pos.hub` (`PosController`, 12 public methods). `W-51` covers shift cash reconciliation and returns; this order covers the other four surfaces: table occupancy linked to a ticket, campaign discount application to a sale, option/price combination validity, and a period report whose totals agree with the posted invoices.

#### W-68 · Productivity screens: notepad, phonebook, price lists, customizer · `16-02` · 3 d
> **Status 3 Dec 2026 — OPEN.** Notepad, phonebook, price lists and customizer are partial screens with no tested behaviour.

`erp.notepad` (+ toggle), `erp.phonebook`, `erp.price_lists` (+ update), `erp.customizer` (+ update) are four routed screens, linked from the interface, with no permission, no bilingual labels and no test. Price lists also matter commercially: a bulk percentage change to sale and cost prices is a posting-adjacent action and must be permissioned and audited. Customizer writes tenant identity and JoFotara credentials — it is the highest-risk screen in this group.

#### W-69 · Dead and hidden surfaces · `12-01` · 3 d
> **Status 3 Dec 2026 — OPEN.** The tree still carries dead code: `DocumentLifecycleService`, `TaxEngineService`, `ApprovalService`, `YearEndCloseService`, `OptimisticLockService`, `ThreeWayMatchService`, `FifoInventoryService` and `AgingAndCreditService` have no production caller; 13 new tables are unread.

| `app/Http/Controllers/SalesOrderController.php` is referenced by no route in `routes/web.php`; `app/Services/Integrations/EcommerceSyncService.php` is referenced by nothing at all — not a route, not a controller, not a command. `resources/views/erp/manufacturing.blade.php` and `erp/manufacturing/index.blade.php` both exist for one route. The biometric attendance routes are commented out at `routes/web.php:185-186` with their methods left in the controller. `erp.stream` is an SSE endpoint with no consumer. Either wire each one or delete it in a commit that says which; a half-wired module is indistinguishable from a missing one in an audit and costs maintenance in both cases.

#### W-70 · Seeders and demo data · `17-01`, `19-02` · 2 d
> **Status 3 Dec 2026 — PARTIAL.** Two seeders exist (`DatabaseSeeder`, `UserSeeder`); no demo tenant, no golden-case fixtures.

`DatabaseSeeder` and `UserSeeder` exist; nothing in the repository states what a clean install contains. Add a deterministic seed that produces a chart of accounts, a tax code at 16%, one customer, one supplier, one product with a valuation layer, and one posted invoice — then use it as the fixture for the feature suite in `W-05`, so tests stop fabricating schema (`B-03`).

**Total ≈ 277 developer-days** (the seven `CT-15…CT-21` items add ≈ 14 d inside `W-03`, `W-04`, `W-06`, `W-22` and `W-63`; they are not separate orders because they touch the same files), plus roughly one day of contingency per phase. Sequencing and gates are in §11.

---

## 8. Data model delta

**94 tables exist (v1.0 counted 84).** The delta is now two-sided: things the specification requires that are still absent, and things that were added since the audit and are not connected to anything.

### 8.1 Still missing — verified by searching every migration

| Missing table | Clause | Why it blocks a clause | Work order |
|---|---|---|---|
| `companies` | 13-01 | Permissions must scope by company; only tenants exist | 2 d, unscheduled |
| `branches` | 13-01, 15-01 | Branch-level scoping and per-branch reporting are impossible | 2 d, unscheduled |
| `exchange_rates` | 13-01, 02-02, 03-02 | Foreign-currency postings have no dated rate source; `currencies` exists without rates | 2 d, unscheduled |
| `tax_transactions` | 03-05 | No per-document rule snapshot, so history cannot be re-explained | `W-17` |
| `einvoice_submissions` | 04-03 | Submission audit must be separate from the outbox work queue | `W-25` |

### 8.2 Created since v1.0 and read by nothing

Thirteen tables were added in the 2–3 December work. Each one was checked by searching every non-migration file for the table name: **all thirteen return zero application references.** They are schema, not scope.

| Table | Added by | The behaviour it was meant to unlock |
|---|---|---|
| `attachments` | `create_procurement_hr_saas_tables` | Document management and retention (11-05, 19-03) |
| `plans`, `subscriptions` | same | SaaS commercial model (19-01) |
| `contracts` | same | Employment and service terms (09-01) |
| `purchase_requisitions`, `rfqs`, `supplier_quotes` | same | Requisition → RFQ → comparison (06-01) |
| `bank_accounts` | `create_bank_accounts_and_batches` | Statement import and reconciliation (08-01) |
| `batches` | same | Expiry and batch cost (07-01) |
| `tax_snapshots` | `create_tax_snapshots_table` | Tax rule snapshot per document (03-05) |
| `payroll_rules` | `phase4_p1_modules_ai` | Statutory payroll from data, not constants (09-02) |
| `serial_numbers` | `phase2_compliance_supply_chain` | Serial tracking (07-01) |
| `project_costs` | `phase4_p1_modules_ai` | Project margin from postings (10-03) |
| `hotel_rooms`, `hotel_bookings`, `hotel_guests` | `create_procurement_hr_saas_tables` | Hospitality (W-66) — the only one with a partial screen path |

**Why this matters for the score.** A table that nothing reads cannot earn a point under §2.1, however complete the migration looks. Five points of §06 and §11 currently look built and score zero; that is the single largest block of illusory progress in the tree.

### 8.3 The rule from here

Do not report a table as delivered scope until (a) something writes it, (b) something reads it back into a screen or a posting, and (c) a test asserts the round trip. The 13 tables above are the backlog that proves the rule is needed.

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
| **0 · Stabilise** | the open remainders of `B-05` and `B-03`; `W-03`, `W-04`, `W-06`, `W-07` (`W-01`, `W-02`, `W-05` are done) | Clean clone runs the suite; every route has a permission; the register exists | **G1** |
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
| 01-04 | Operating timezone is Asia/Amman | ✓ | `test_operating_timezone_is_asia_amman` | pipeline run, 3 Dec | — | Closed |
| 02-02 | Lifecycle transition map enforced | ½ | `lifecycle_transition_matrix` | — | — | Map exists; `DocumentLifecycleService` has no caller |
| 03-01 | Effective-dated rules; zero-rated vs exempt | ½ | `zero_rated_and_exempt_post_differently` | — | — | Lookup works, categories do not |
| 04-04 | Timeout reconciled before resend | ½ | `timeout_enters_uncertain…` | — | — | Resends unreconciled |
| 15-01 | Permission matrix scoped by company and branch | ½ | `every_route_has_a_declared_permission` | — | — | Test is hollow; 9 of 157 routes gated |

**Rules for the register:** status is `0`, `½` or `✓` and nothing else. `✓` requires a test name **and** an evidence link. A row with a test but no evidence link is `½`. A row whose test does not fail when the behaviour is removed is `0`, regardless of what the test is called.

---

## 13. Handover prompt for the implementing agent

Paste this with the repository attached. It is written to constrain the agent, not to motivate it.

> You are implementing `docs/GAP-REPORT-100.md` against *Jordan ERP Specification v2.0*. Start from **§14.3**, which orders the open work by risk and cost. Skip every item whose status line says **DONE** — `B-01`, `B-02`, `B-03` (except its two fabricated tests), `B-04`, `CT-01`, `CT-17`, `W-01`, `W-02`, `W-05` are already closed and re-doing them wastes the first week. For `PARTIAL` items, read the status line: it names what exists, so you implement only the missing half. Appendix C is the surface index: every module and every screen in the system with the clause and work order that covers it, and §C.4 gives the commands that regenerate the lists it was built from. Do not start Phase 1 until every Phase 0 gate item is green.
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

---

## 14. What is exactly missing, as of 3 December 2026

This section is the answer to one question: **what stands between the tree as it is and a score computed from the register rather than from inspection.** Everything here was verified by reading the current files; nothing is carried over from v1.0 unchecked.

### 14.1 Evidence that must be replaced before a point is claimed

Ten tests pass today without proving that the application behaves correctly. Under §2.1 they are worth **0**; five of them are worth **½** at best. Do not count them when you recompute the score, and replace them as part of the work order named.

| Test | What it asserts today | Worth | Must exist instead |
|---|---|---|---|
| `Feature/RoutePermissionAuditTest` | Every `erp.*` route gathers `web` — which every route gathers | **0** | A gate check that fails on any route without `EnforcePermission` or `can:` (`W-06`) |
| `Unit/ErrorSanitizerTest` | `new AccountingException("x")->getMessage() === "x"` | **0** | A renderer test proving no raw exception reaches the view (`CT-18`) |
| `Unit/ObservabilityAndConcurrencyTest` | Version bump on a table the test creates; service has no caller | **0** | A draft-save conflict through the controller (`CT-12`) |
| `Unit/Phase1LifecycleTest` | Transition map on a table the test creates; service has no caller | **½** | Posting a document and asserting the illegal transition is refused (`CT-07`) |
| `Unit/ConfigAndPaginationTest` | `config('pagination.per_page') >= 10` | **0** | A list screen returning a paginated payload (`CT-19`) |
| `Unit/ApprovalThresholdTest` | Three config values equal three constants | **0** | An invoice over threshold blocked until a second user approves (`W-10`) |
| `Unit/ThemeServiceTest` | Palette array resolution | **½** | A rendered page carrying tenant colours (`CT-03`) |
| `Unit/LocaleAndThemeTest` | Middleware sets locale on a synthetic request | **½** | An HTTP request returning translated copy (`CT-05`) |
| `Unit/GoldenCasesCompletionTest::test_gc10_and_gc12…` | An array contains its own members; stock is a local variable | **0** | Outbox terminal states in the database; two reservations against one unit (`W-33`, `W-59`) |
| `Unit/GoldenCasesCompletionTest::test_gc06/07/08/09` | Arithmetic on constants and direct service calls | **½** | The same numbers produced by posting through the app (`W-59`) |

### 14.2 Built but not connected

| Kind | Count | Items |
|---|---|---|
| Services with no caller | 8 | `DocumentLifecycleService`, `TaxEngineService`, `ApprovalService`, `YearEndCloseService`, `OptimisticLockService`, `ThreeWayMatchService`, `FifoInventoryService`, `AgingAndCreditService` |
| Tables with no reader or writer | 13 | §8.2 |
| View files no controller renders | 18 | 74 files, 56 rendered names |
| Translation files no view uses | 6 | `lang/ar/{accounting,messages,nav}.php`, `lang/en/…` |
| Routes with no permission | 148 | `CT-13` |

This table is the cheapest work in the document. Wiring eight existing services and thirteen existing tables would, on its own, move §02, §03, §06, §07, §09, §10 and §11 by roughly six points — because the hard part (the model) is already built.

### 14.3 The open defects, in the order they must be fixed

Order is chosen by risk × cost, not by section number. Do not reorder the first four.

| # | Defect | The fix | Work order | Days |
|---|---|---|---|---|
| 1 | 148 routes have no permission and the API group has **no middleware at all** (`routes/web.php:200`) | Gate every group; allowlist login/setup/health; make the route test fail on an ungated route | `B-05`, `W-06` | 6 |
| 2 | A submission timeout is resent with no reconciliation (`CT-09`) | Add `uncertain`; look up before resend; never resend without a key | `W-23`, `W-24` | 6 |
| 3 | Raw exception messages reach users (20 sites) | One renderer, one flash contract, tests on the failing path | `CT-18` | 1 |
| 4 | 126 screens round money to two decimals and 65 columns cannot store three | One formatter everywhere; widen the remaining columns in one migration | `W-03`, `CT-16` | 4 |
| 5 | The lifecycle map exists and is called by nothing | Route every status write through `transition()` | `CT-07`, `W-08` | 2 |
| 6 | No optimistic concurrency on any draft | Version column, `If-Match`, 409 path through the controller | `CT-12` | 2 |
| 7 | Dashboard shows fabricated totals and fixed-width bars | Real aggregates; bars scaled from them | `CT-04`, `W-56` | 3 |
| 8 | Every list loads its whole table (1 paginate in the codebase) | Paginate the list endpoints and screens | `CT-19` | 3 |
| 9 | No composite tenant key; 104 loose reference columns | Composite FKs on the money and stock tables first | `CT-15` | 5 |
| 10 | Posted documents other than journals are mutable | Guard model + reversal path + refusal test | `CT-08`, `W-09` | 2 |
| 11 | Seven screens unreachable; 18 views unrendered | Navigation entries or deletion by decision | `CT-06`, `W-69` | 2 |
| 12 | Bilingual mode is a label swap; palette is hard-coded | Server-side catalogue calls; tenant palette in the layout | `CT-05`, `CT-03`, `W-57` | 6 |
| 13 | Tax is recomputed at print time | Write `tax_snapshots` at posting | `W-17` | 3 |
| 14 | CI has no gates | Migration dry run, route gate, coverage floor, artefact retention | `W-61` | 3 |

### 14.4 What each milestone buys

| Milestone | Closes | Score after (from the register) |
|---|---|---|
| Defects 1–3 | Permission matrix, outbox reconciliation, error rendering | ≈ 64 |
| Defects 4–8 | Money scale, lifecycle wiring, concurrency, dashboard, pagination | ≈ 70 |
| Defects 9–13 | Tenant keys, immutability, navigation, i18n, tax snapshot | ≈ 75 |
| `W-17…W-27` | Tax categories, registers, e-invoice archive and reconciliation | ≈ 80 |
| `W-28…W-35` | Purchasing chain, serials, inventory reconciliation | ≈ 84 |
| `W-36…W-46` | Quote-to-cash, banking, API contract and idempotency | ≈ 89 |
| `W-47…W-58` | Payroll rules, projects, POS, assets, contracts, dashboard, i18n, AI | ≈ 95 |
| `W-59…W-65` | Golden cases 06–12 for real, NFR suite, gates, docs, sign-off | ≈ 99 |
| `W-66…W-70` | Hospitality, POS surface, productivity screens, dead code, seeders | 100 |

The jump from 60 to 64 costs about 13 days. The jump from 95 to 100 costs about 25. Plan the funding accordingly.

### 14.5 The single test of whether the document is finished

The document is finished when **the register in §12 has 100 rows, every `✓` row cites a test that fails when the behaviour is removed and an evidence artefact, and `docs/handover/acceptance-signoff.md` is signed.** Nothing else establishes 100%. A green suite is not evidence; a green suite of tests that assert configuration is the opposite of evidence.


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

### D.3 Services — 28 files

Six services were added after v1.0: `Accounting/AgingAndCreditService`, `Accounting/DocumentLifecycleService`, `Accounting/OptimisticLockService`, `Accounting/YearEndCloseService`, `Procurement/DuplicateInvoiceDetectionService`, `Security/ThemeService`. **Four of the six have no caller in the application** (aging, lifecycle, optimistic lock, year-end); duplicate-invoice detection has one, the theme service is read by the layout. The table below lists the 22 measured in v1.0; fifteen of those still have no caller either.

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
| `app/Models/User.php` | **The only model for 94 tables** — everything else uses the query builder | `13-01`…`13-05`; no casts mean money returns as strings and dates as strings: `CT-02`, `CT-16` |
| `app/Providers/AppServiceProvider.php` | Container registration | No gap of its own; re-read when `CT-21` splits `ErpController` |

### D.5 Tests — 25 files, 47 tests, 5 feature files

The count improved; the strength of the assertions did not improve as much. Read this table with §14.1 open beside it.

| File | Tests | What it proves | Verdict |
|---|---|---|---|
| `Feature/SchemaMigrationsTest.php` | — | Real migrations build the schema | genuine |
| `Feature/Phase3To5SchemaTest.php` | — | Real migrations, phase 3–5 tables | genuine |
| `Feature/TenantIsolationHttpTest.php` | 1 | `EnforcePermission` returns 403 when context is missing | genuine, narrow |
| `Feature/RoutePermissionAuditTest.php` | 1 | Nothing — `web` counts as a guard | **0** |
| `Feature/Phase0GateFeatureTest.php` | — | A page responds with 302 or 403 | weak |
| `Unit/LedgerAndIsolationTest.php` | 3 | Balanced entries, two-tenant isolation | genuine |
| `Unit/Phase1FinancialCoreTest.php` | 3 | Financial core posting | genuine |
| `Unit/Phase1LifecycleTest.php` | 2 | Transition map — on a fabricated `invoices` table | **½** (map only) |
| `Unit/Phase1ServicesTest.php` | — | Services in isolation | ½ |
| `Unit/MoneyAndPeriodGuardTest.php` | 2 | `Money::format` 3 dp; `PeriodGuard` rejects a closed period (fabricated fiscal tables) | ½–genuine |
| `Unit/GoldenCasesTest.php` | 2 | GC-01…GC-04 through posting | genuine |
| `Unit/GoldenCasesCompletionTest.php` | 5 | GC-06…GC-12 — four are arithmetic on constants, one is an array containing itself | **0…½** |
| `Unit/ObservabilityAndConcurrencyTest.php` | 1 | Locking on a fabricated `draft_docs`; the service has no caller | **0** |
| `Unit/ErrorSanitizerTest.php` | 1 | An exception returns its own message | **0** |
| `Unit/ApprovalThresholdTest.php` | 1 | Config keys equal constants | **0** |
| `Unit/ConfigAndPaginationTest.php` | 1 | `pagination.per_page >= 10` | **0** |
| `Unit/LocaleAndThemeTest.php` | 1 | Middleware sets locale on a synthetic request | ½ |
| `Unit/ThemeServiceTest.php` | 1 | Palette resolution; nothing renders it | ½ |
| `Unit/Phase2SupplyChainTest.php`, `Phase3RevenueTreasuryTest.php`, `Phase4P1AndAiTest.php`, `Phase5EcommerceTest.php`, `Phase2And3BatchTest.php`, `DocumentLifecycleAndOutboxTest.php` | — | One or two tests per whole phase | ½ at best |

Nothing here exercises a screen through HTTP with a session, a tenant and a permission. That is why `CT-13`, `CT-18` and `CT-19` survived v1.0 and are still open.

### D.6 Migrations and views

38 migrations create 94 tables: five required tables are still missing (§8.1), thirteen new ones are unread (§8.2), 65 money columns are still `decimal(15,2)` (`CT-16`), and there is no composite tenant foreign key (`CT-15`). The 74 view files are mapped by module in Appendix C.1; controllers render 56 distinct view names, the seven known orphans are in C.3, and `lang/` now holds six translation files that no view calls (§14.1, `CT-05`).

---

## Appendix E — Every number in this report, and the command that produces it

Every count below was re-taken on **3 December 2026** from the working tree. The command in the third column regenerates it; if a number here disagrees with the command, the command wins.

| Claim | Value | Command (from the application directory) |
|---|---|---|
| Application files | 56 | `find app -name '*.php' \| wc -l` |
| Controllers | 14 (+5 traits) | `ls app/Http/Controllers/*.php \| wc -l` |
| Controller methods | 188 | `grep -rh 'public function' app/Http/Controllers/*.php app/Http/Controllers/Concerns/Erp/*.php \| wc -l` |
| Largest trait | 1,077 lines | `wc -l app/Http/Controllers/Concerns/Erp/*.php` |
| Services | 28 | `find app/Services -name '*.php' \| wc -l` |
| Services with no caller | 8 of 16 checked | `for s in …; do grep -rl "$s" app \| wc -l; done` |
| Migrations | 38 | `ls database/migrations \| wc -l` |
| Tables | 94 | `grep -rho 'Schema::create' database/migrations \| wc -l` |
| New tables with 0 references | 13 | `for t in …; do grep -rl "$t" app \| wc -l; done` |
| Views | 74 | `find resources/views -name '*.blade.php' \| wc -l` |
| View names rendered by controllers | 56 | `grep -rhoE "view\('[a-z0-9._-]+'" app/Http/Controllers \| sort -u \| wc -l` |
| Route declarations | 157 | `grep -c 'Route::' routes/web.php` |
| Named `erp.*` routes | 138 | `grep -ohE "name\('erp\.[a-z0-9._]+'" routes/web.php \| sort -u \| wc -l` |
| Routes with a permission gate | 9 | `grep -c 'EnforcePermission' routes/web.php` |
| Routes using `can:` | 0 | `grep -c 'can:' routes/web.php` |
| Tests / assertions | 47 / 248 | `php artisan test` |
| Test files | 25 (20 unit, 5 feature) | `find tests -name '*Test.php' \| wc -l` |
| Tests that prove no application behaviour | 5, plus 5 half-proofs | §14.1 |
| Money at two decimals | 126 | `grep -rho 'number_format([^)]*, 2)' resources/views app \| wc -l` |
| Money at three decimals | 84 | `grep -rho 'number_format([^)]*, 3)' resources/views app \| wc -l` |
| Calls through `Money::` | 60 | `grep -rn 'Money::' app resources/views \| wc -l` |
| `decimal(15,2)` money columns | 65 | `grep -rhoE "decimal\('[^']*', 15, 2\)" database/migrations \| wc -l` |
| `decimal(15,3)` money columns | 62 | `grep -rhoE "decimal\('[^']*', 15, 3\)" database/migrations \| wc -l` |
| `foreignId` / `constrained` | 44 / 43 | `grep -rho 'foreignId(' … \| wc -l` |
| Composite foreign keys | 0 | `grep -rho 'foreign(\[' database/migrations \| wc -l` |
| Loose `unsignedBigInteger` reference columns | 104 | `grep -rho 'unsignedBigInteger' database/migrations \| wc -l` |
| Paginated screens | 1 | `grep -rc 'paginate(' app/Http/Controllers/` |
| `catch` blocks / `getMessage()` prints | 22 / 20 | `grep -rn 'getMessage()' app/Http/Controllers \| wc -l` |
| Custom exception classes | 4 | `find app -name '*Exception.php' \| wc -l` |
| Translation catalogues / calls | 6 files / 0 calls | `find lang -type f`; `grep -rn '__(' resources/views` |
| Brand colour occurrences | 837 | `grep -rho '#1F2E4A' resources/views \| wc -l` |
| Scheduled/worker documentation | 1 file | `docs/operations/runbook.md` |
| CI gates | lint + test | `.github/workflows/ci.yml` |

**Prepared from a direct audit of the working tree on 2 December 2026 and re-verified item by item on 3 December 2026.** Everything asserted in §3 and §5 was read from the repository at that revision; nothing was taken from a prior report. Where a claim could not be verified without running the suite, it is marked as an estimate rather than a result. The two specification hashes at the top exist so that this report can be re-validated against the exact documents it was written from.

**One honest sentence:** the remaining 40 points are not 40% more features — roughly half of them are evidence and wiring for work that already exists, and those are the cheapest points in the document. The expensive half is Phase 3 and Phase 4. Do Phase 0 properly and the number becomes trustworthy; skip it and it becomes another estimate nobody believes.

