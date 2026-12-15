# PRD-003 supplement — FR-D1 … FR-G2

**Status:** binding build contract. **Date:** 6 December 2026.

PRD-003 §5 names FR-D1, FR-D2, FR-E1…E5, FR-F1, FR-F2, FR-G1 and FR-G2 in the
release train, but the requirement bodies in §6 stop at FR-C6. This supplement
supplies the missing text from the only evidence the PRD does give — the phase
exit criteria in §5, the point allocation in §2.1, the constraints in §3.2 and
the deliverable counts in §3.1 — so that every remaining point has a stated,
testable behaviour instead of an identifier.

Nothing here changes the stack or re-opens architecture.

## P2 remainder — commercial operations

The P2 exit criterion is: *"A lead can travel to a signed recurring contract; a
supplier debit note nets correctly; **collections have owners and promises**."*
FR-B1…B5 deliver the first two clauses. The third is FR-D1/D2.

### FR-D1 — Collections workbench: ownership and promises (clause 06-03)

**State at v8.6:** aging report only; no owner, no promise, no follow-up.

**Requirement.**

- Every customer with overdue invoices gets a **collection case** on refresh,
  carrying total overdue, oldest due date and an assigned **owner**.
- An **action log** per case (call, email, visit, note) with outcome.
- A **promise to pay** records the promised date and amount, moves the case to
  `promised`, and is **broken automatically** when the date passes unpaid.
- A case resolves itself when the customer is no longer overdue.
- A per-collector summary: open cases, overdue value, promises outstanding,
  broken promises.

**Acceptance criteria.**

1. A customer with a JOD 1,160.000 invoice 30 days past due appears once with
   `total_overdue = 1160.000` and `oldest_due_date` equal to the invoice date.
2. Assigning an owner stores the owner and audits the change.
3. Recording a promise for a future date sets the case to `promised`; running
   the break job after that date sets `broken` and writes a case action.
4. A case whose invoices are settled becomes `resolved` on the next refresh.
5. The screen renders bilingually and every route is permission-gated.

### FR-D2 — Dunning levels and reminder scheduling (clause 06-03, 05-04)

**State at v8.6:** nothing.

**Requirement.**

- Configurable **dunning levels**: level number, days overdue, bilingual
  template text, active flag.
- `php artisan dunning:run --date=…` issues the *highest applicable* level once
  per customer per calendar month, idempotently, and records each issue in the
  delivery log so a reminder is auditable.
- Running twice for the same month produces one issue.
- A customer below the first level is not dunned.

**Acceptance criteria.**

1. A customer 31 days overdue at levels 15/30/60 receives level 2, not level 1.
2. Running the command twice in one month creates exactly one issue.
3. The issue writes one `message_deliveries` row with status `queued`.
4. A customer 5 days overdue receives nothing.

## P4 — platform and evidence

The P4 exit criterion is: *"Third-party integration can be built against the API
without the UI; load, accessibility and penetration findings are closed."*

| ID | Requirement | Acceptance criterion that earns the point |
| --- | --- | --- |
| **E1** | **API write surface.** Hashed bearer tokens with tenant scope and abilities; `POST /api/v1/customers` and `POST /api/v1/journal-entries` accept JSON, reject an unauthenticated call with 401, and require an `Idempotency-Key` for postings. | A token-authenticated write creates a customer in the token's tenant; replaying the same idempotency key creates one journal entry, not two; a token from tenant A cannot write into tenant B. |
| **E2** | **Signed webhooks.** Already delivered in v7.9 (HMAC header, timestamp tolerance, retry command, screen). This supplement only re-asserts it. | `WebhookDeliveryTest` covers signature verification, replay tolerance and tenant scoping. |
| **E3** | **Audit integrity.** `php artisan security:audit-integrity` recomputes a hash chain over `audit_logs` and reports the first broken row; `AuditService` stamps `row_hash` and `prev_hash` on every write. | Tampering with a stored audit row makes the command fail and name that row; an untouched log passes. |
| **E4** | **Recovery drill.** `php artisan system:backup-drill` copies the database, opens the copy, counts tables and rows, records the measured RTO in `system_drills` and writes a drill report under `storage/app/drills/`. | The command exits 0, records a positive `rto_seconds`, and the restored copy has the same table and row counts as the source. |
| **E5** | **Performance evidence.** `php artisan system:performance` times four named read paths, records milliseconds and query count per probe with a budget verdict. | Four samples are recorded and each carries `within_budget`; a probe over budget is reported as a failure, not hidden. |
| **F1** | **Report drill-down and export.** A variance figure links to the journal list that produced it (`/reports/budget-drilldown`), and the variance report exports CSV. | The drill-down returns only journals for the selected account and period, and the CSV download carries the same rows as the screen. |
| **F2** | **Dashboard depth.** A deterministic insight engine (no external model) surfaces overdue-AR ratio, cash position, open promises and the largest overdue exposure, each with severity, on `/insights`. | A seeded overdue invoice produces a high-severity insight naming the customer; the screen renders in both languages. |
| **G1** | **The thirteen documents of §8.** A register names each document, its path and owner; `php artisan docs:verify` fails if any is missing. | All thirteen exist and the command exits 0; deleting one makes it list exactly that document. |
| **G2** | **Posting manual and traceability.** `docs/POSTING-MANUAL.md` documents every automatic posting introduced by FR-A1…A6 (accounts, sides, source key, reversal behaviour), and `docs/traceability-matrix.md` maps all 26 requirements to code, test and status. | `php artisan conformance:score` recomputes the score from the matrix, the documents and the gate register, and prints the arithmetic it used. |

## P5 — certification

P5 is gate-held. Code can produce the evidence pack; only a named human can
sign it. The register in `docs/signoffs/README.md` lists ten gates, all
`UNSIGNED`; the phase table's "seven" is read as the ten in §9 because the
larger number is the one that governs the score.

**Acceptance criterion for the code half:** `php artisan conformance:score`
reports the code points earned, the gate points withheld, and the signed-gate
count it read from the register — and refuses to print 100 while any gate is
unsigned.
