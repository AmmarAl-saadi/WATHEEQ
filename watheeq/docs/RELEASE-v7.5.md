# Watheeq ERP — Release v7.5

Date: 2026-12-04
Scope: specification §03-05 (tax explanation), §09-02 (statutory payroll rules), §10-03 (project costing to the ledger).

## 1. §03-05 — Tax is frozen with the document

**Problem.** An invoice carried a tax total but not the rule or rate behind it. After a
rate change, a historical invoice could no longer be explained to an auditor.

**What changed**

- `App\Services\Accounting\TaxSnapshotService` — records, per posted invoice, one row per
  distinct tax rate: `tax_rule_id`, `tax_code`, `category`, `rate`, `taxable_base`,
  `tax_amount`, tenant-scoped.
- `PostingService::createInvoice()` now resolves the rate with `TaxEngineService::resolveRule($tenant,'VAT',$date)`
  first and only falls back to the tenant default when no rule covers the invoice date.
  A back-dated invoice can no longer be taxed with a rate that only applies later.
- After the journal posts, the applied tax is frozen into `tax_snapshots` for both
  `invoice_sale` and `invoice_purchase`.
- `TaxSnapshotService::explain()` and `::taxTotal()` read the frozen rows back
  (per document, and per type/date window for declarations).

**Guarantee.** Changing a tax rule today never rewrites what a posted document says.

## 2. §09-02 — Statutory payroll rules are effective-dated

**Problem.** SSC percentages lived only in `system_preferences`. A back-dated payroll
month was computed with today's rate, and there was no record of which decree applied.

**What changed**

- `App\Services\Accounting\PayrollRules` — reads `payroll_rules` (already in the schema)
  for the rule in force during the payroll month; falls back to preferences when no rule
  covers that month, so existing installs behave identically until a rule is entered.
- `PayrollService::preview()` now uses `PayrollRules::settingsFor($tenant, $month)` and
  `configuredFor()`, so a 2025 month uses the 2025 decree.
- New screen section on **HR → Payroll**: record a rule (name, employee %, employer %,
  cap, from/to) and list the rule currently in force for the selected month.
- Overlap protection: `PayrollRules::store()` refuses a rule whose period intersects an
  active one, and refuses `effective_to` before `effective_from`.
- Route: `POST /hr/payroll/rules` (`erp.hr.payroll.rules.store`, permission `hr.manage`).

## 3. §10-03 — Project costs reach the ledger

**Problem.** `project_costs` existed but nothing wrote to it, and project margin was a
typed number (`actual_cost`), not an accounting fact.

**What changed**

- `App\Services\Projects\ProjectCostService` — `add()` posts a balanced journal
  (DR general expense / CR cash · bank · payable · cheques_out), stores the cost row with
  its `journal_entry_id`, increases `projects.actual_cost`, and writes an audit entry.
  `summary()` returns posted cost by type, contract value, budget, margin and budget
  consumption derived from posted entries.
- Period guard applies: a cost dated into a closed period is refused.
- Tenant safety: `project()` resolves the project through `projects.tenant_id`, or through
  `contacts.tenant_id` on legacy schemas without that column.
- New panel on **Projects**: post a cost (project, type, amount, date, payment method,
  description) and see the last 20 posted costs with their journal entry number.
- Route: `POST /projects/{id}/costs` (`erp.projects.costs.store`, permission `projects.manage`).

## Verification

- `php artisan test` — **107 passed (788 assertions)** (was 95 / 748).
- `php artisan view:cache` — all 75 views compile.
- `php artisan route:list` — both new routes registered behind their permissions.
- New tests: `TaxSnapshotTest` (grouping per rate, rule frozen, tenant isolation),
  `PayrollRulesTest` (historical month, fallback, overlap refusal, backwards dates, new rule),
  `ProjectCostTest` (balanced journal, actual cost, zero amount, foreign tenant, summary).

Not verified: the two new screen sections were not opened in a browser.

## Upgrade steps (cPanel)

1. Upload `watheeq_live_update_v7.5.zip` contents over the application root.
2. Run `database/sql/v7.5_tax_snapshots_payroll_rules.sql` (idempotent; the app tolerates
   the tables being absent, but snapshots and rules stay empty until it runs).
3. No `php artisan migrate` is required and no data backfill is performed: snapshot history
   starts with the next posted invoice.

## Still open

The remaining conformance items are unchanged from the v7.4 handover: bilingual screens
beyond the dashboard (§16-02), tax declaration reports and input-tax recoverability (§03-03,
§03-05 reporting), cash-flow/statement-of-financial-position reports (§02-05), procurement
requisition → RFQ → quote workflow (§06-01), serial numbers (§07-01), attachments and
subscriptions (§11-05), multi-company/branches/exchange rates (§13-01), signed webhooks
(§14-04), and the non-code evidence items N-01…N-07.
