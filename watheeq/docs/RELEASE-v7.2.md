# Watheeq ERP — Release v7.2

**Date** 4 December 2026 · **Base** v7.1 (`548f769`) · **Tests** 82 passed / 482 assertions
**Zip** `Accounting/watheeq_live_update_v7.2.zip`

This release closes the four highest-value open work orders from
`GAP-REPORT-100.md` §14.3 that did not need a new module or a human signature.

---

## 1. CT-02 / CT-16 — money renders with three decimals everywhere

JOD is stored in fils (3 decimals) and the ledger arithmetic already used
`Money`. The **display** did not: 124 Blade call sites printed
`number_format($x, 2)`, so a stored `100.123` rendered as `100.12` and column
totals on screen did not add up.

- All 124 sites across 26 view files now render three decimals.
- `tests/Feature/MoneyDisplayPrecisionTest` scans `resources/views` and fails if
  a two-decimal money format reappears.
- Quantities (`number_format(..., 0)`) and FX rates (`..., 4`) are untouched.

**No schema change.**

---

## 2. CT-17 / §15-01 — RBAC is the permission matrix, not a role name

`WatheeqAuthMiddleware` carried a hand-written URL→module map whose only real
denial was "the cashier may not open reports, HR, taxes or JoFotara". Every
other non-admin role passed every screen. It has been deleted.

- Authorisation is now owned by `EnforcePermission` + `PermissionService`, which
  every route already carries (v7.1 B-05) and which reads `role_permissions`.
- `database/sql/v7.2_rbac_roles_bootstrap.sql` creates the four standard roles
  (`admin`, `accountant`, `cashier`, `viewer`), maps the 53-permission catalogue
  onto them, and assigns `admin` to every existing super-admin. Idempotent.
- `WATHEEQ_LEGACY_RBAC_OPEN` (default `true`) keeps unassigned accounts working
  during the upgrade. After running the SQL and reviewing Admin → Permissions,
  set it to `false` and run `php artisan config:clear`.
- `tests/Unit/RbacMiddlewareTest` proves the cashier block is gone, that a grant
  works for any role, and that the bridge covers only users with no role at all.

**SQL required:** `database/sql/v7.2_rbac_roles_bootstrap.sql`.

---

## 3. §04-04 / §04-05 / W-24 / GC-10 — reconcile before resend

A timed-out submission was quarantined as `uncertain` (v7.1) but nothing could
resolve it, and the hub showed no reconciliation state.

- `JoFotaraService::fetchSubmissionStatus()` asks JoFotara for the invoice's
  state by UUID and returns one of `accepted`, `not_found`, `unknown`,
  `simulated`.
- `POST /jofotara/{id}/reconcile` maps the outcome: **accepted** → outbox
  `accepted`; **404 (confirmed absent)** → `pending` with `next_retry_at = now()`
  so the relay may resend safely; **anything else** → stays `uncertain` and the
  operator is told to retry the reconciliation, not the submission.
- The JoFotara hub now lists every `uncertain`, `dead` and `rejected` outbox row
  with its attempt count and a **مطابقة** action.
- `tests/Unit/JoFotaraReconciliationTest` covers all four outcomes, a missing
  UUID (never queried) and cross-tenant access.

---

## 4. §02-04 — fiscal periods and year-end close are now reachable

`fiscal_periods` existed with no caller and `YearEndCloseService` had none either.

- New `/fiscal-calendar` screen (Settings menu): fiscal years with revenue,
  expense and net profit computed from `journal_entry_lines`; create a period,
  close it, reopen it, close the year.
- Closing a period makes `PeriodGuard` refuse any posting dated inside it — the
  guard already read the table; nothing could write it until now.
- Year-end close closes the year and all its periods and reports the net profit
  carried forward.
- `tests/Unit/FiscalCalendarTest` covers closed-period rejection, open-period
  posting, year close, double close and cross-tenant access.

**No schema change.**

---

## 5. §14-01 / §14-02 — API v1 depth and contract

- New read endpoints: `/api/v1/journals` (with lines, `from`/`to` filters),
  `/tax-declarations`, `/payroll-runs`, `/projects`, `/fiscal-periods`,
  `/jofotara-submissions`.
- A single paging contract on every collection: `page` (1+), `per_page` (1–200,
  default 50), and a `meta` block with `page`, `per_page`, `total`, `pages`.
- Every response carries `tenant_id` and `correlation_id`, and sets the
  `X-Correlation-Id` header that the audit log records.
- Tables that do not exist in a given installation return an empty, correctly
  shaped payload instead of a 500.
- `openapi.json` documents all 13 paths.

---

## 6. Deployment

1. Upload the zip (it never contains `.env` — your live credentials stay).
2. Run in phpMyAdmin, in this order:
   - `database/sql/v7.1_permission_catalogue.sql` (if not already run)
   - `database/sql/v7.2_rbac_roles_bootstrap.sql`
3. Review Admin → Permissions per tenant.
4. When every user has a role: `WATHEEQ_LEGACY_RBAC_OPEN=false` in `.env`, then
   `php artisan config:clear` (or clear `bootstrap/cache/config.php`).
5. No migrations to run; no `vendor/` change.

---

## 7. What this release does **not** close

Still open from `GAP-REPORT-100.md`, in the order the report recommends:

| Item | Why it is still open |
|---|---|
| `CT-05` / §16-02 | Page bodies, tables and forms are still Arabic-only; only navigation is translated. A full bilingual sweep across 74 views is a large, separate change. |
| §03-03 / §03-05 | Input-tax recoverability, customs evidence and `tax_transactions` snapshots need new tables and posting rules. |
| §06-01 | Requisitions / RFQ / supplier quotes do not exist as tables. |
| §07-01 / §07-05 | Serial and batch tracking, and the two-reservation concurrency proof. |
| §08-01 / §08-04 | Statement import, `bank_accounts`, cash-flow forecast. |
| §09-02 | `payroll_rules` is still not read by the payroll engine. |
| §10-03 | Project margin from ledger postings. |
| §11-02 / §11-03 | Asset disposal/revaluation and manufacturing consumption/variance. |
| `N-01`…`N-07` | Signed legal matrix, accountant sign-off, independent security review, live ISTD acceptance, stakeholder sign-off. **These cannot be earned by code.** |

The gap report's own estimate for the remaining build was ≈262 developer-days;
this release removes the cheapest and highest-leverage part of it.
