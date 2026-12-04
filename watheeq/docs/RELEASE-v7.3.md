# Watheeq ERP — Release v7.3

**Date** 4 December 2026 · **Base** v7.2 (`9cff225`) · **Tests** 88 passed / 499 assertions
**Zip** `Accounting/watheeq_live_update_v7.3.zip`

## §16-01 — Executive dashboard, built to the visual appendix

The specification's visual appendix defines the executive dashboard as six
figures, a six-month sales series, a project-profitability card and an action
centre. The previous screen showed four counters and a static bar comparison,
and the gap report scored §16-01 at **0**.

### The screen now shows exactly the appendix's set

| Card | Source | Notes |
|---|---|---|
| Sales · المبيعات | `invoices` (type = sale, grand total) | links to the invoice list |
| Gross profit · الربح الإجمالي | ledger revenue − COGS (account `501`) | falls back to the ledger revenue, then to sales |
| Net profit · صافي الربح | ledger revenue − all expense accounts | coloured by sign |
| Receivables · الذمم المدينة | customer contact balances | links to the aging report |
| Cash · النقدية | accounts `101` + `102` | links to the chart of accounts |
| Inventory · المخزون | Σ quantity × cost price | links to products |

### Monthly sales · المبيعات الشهرية

Six months ending in the current month, oldest first, labelled in Arabic with
the Latin month under each bar, and the six-month total in the header. Bar
heights are proportional to the real postings; an empty month renders at the
2 % floor rather than disappearing.

### Project profitability · ربحية المشروع

Contract value, expected cost, gross profit and margin, plus three progress
bars: completion, budget consumed (actual ÷ expected) and cash collected
(collected ÷ contract). The largest contract of the tenant is shown; the panel
links to the full projects screen and explains itself when no project exists.

**Tenant safety:** the legacy `projects` table has no `tenant_id` column, so the
card is scoped through the project's customer and returns nothing for a foreign
tenant. A test covers that case.

### Action centre · مركز التنبيهات

- Upcoming cheques (under collection / deposited, due date ≥ today, next three).
- Products at or below their reorder point.
- Invoices rejected by JoFotara.
- Payables total.

### Implementation

- New `app/Services/Reporting/DashboardMetricsService.php` — the figures live in
  one tested place instead of the controller.
- `ErpController::dashboard()` is now a thin view composer over that service.
- `resources/views/erp/dashboard.blade.php` rebuilt to the appendix layout; the
  quick-action tiles and the sales/expense/purchase comparison are retained
  below it.
- `tests/Unit/DashboardMetricsTest` — 6 cases: ledger-derived profit, sales
  fallback, inventory value and low-stock count, six-month series, project
  margin/progress, cross-tenant isolation.

**No schema change, no migration, no SQL script.**

---

## What is still not "exactly like the document"

The specification is 20 sections of behaviour, not one screen. Matching it
literally still requires the items listed in `RELEASE-v7.2.md` §7 — most
importantly bilingual page bodies and printed documents (§16-02), tax-rule
snapshots and input-tax recoverability (§03-03/§03-05), the procurement front
end (§06-01), statutory payroll rules (§09-02), project cost postings to the
ledger (§10-03), and the seven signed artefacts (`N-01`…`N-07`) that code
cannot produce.
