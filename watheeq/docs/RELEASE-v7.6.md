# Watheeq ERP — Release v7.6

Date: 2026-12-04
Scope: §03-05 / §03-03 (periodic ISTD declaration, recoverability split) plus two correctness/security fixes found in the tax centre.

## 1. Declaration engine (§03-05, §03-03)

`App\Services\Accounting\TaxDeclarationService::build($tenantId, $from, $to)` returns:

- `sales` / `purchases` — each with `source` (`snapshots` or `invoices`), document count,
  taxable base, exempt base, tax and gross.
- `output_tax`, `input_tax`, `net_vat` (negative = refundable), `refundable`.
- `salary_withholding` — income tax actually posted by payroll runs whose month falls
  inside the window.
- `total_due` = net VAT + withholding.

**Source precedence.** Frozen `tax_snapshots` are used when they exist for the period,
joined to the invoice for the *document date* and tenant. Installations that predate
snapshots (or periods with no snapshots) fall back to invoice totals, so the declaration
is never blank. Split-rate documents produce a `by_rate` breakdown.

## 2. Fixed: tax centre leaked other tenants' invoices

`taxCenter()` queried `invoices` with no `tenant_id` filter, so a multi-tenant install
showed every company's sales and purchases on the tax page and in the printed declaration.
It is now scoped to the active tenant.

## 3. Fixed: the period filter used the wrong date

The filter matched `created_at` (the entry date), so an invoice dated 30 June but keyed in
on 2 July dropped out of the June declaration. It now uses the document `date`, with
windows for a year (`YYYY`) or a month (`YYYY-MM`).

## 4. Fixed: fake withholding figure

The withholding card was the literal `135.00` ("sample calculated withholding tax from HR")
and a second card always printed `0.00`. Both are gone: withholding is the sum of
`payroll_runs.income_tax` for the months inside the period, and the second card reports the
real net VAT and total due with the declaration's provenance.

## 5. Fixed: tax profile wrote to tenant 1

`updateTaxSettings()` updated `tenants` where `id = 1`, so in a multi-company install every
tenant's tax number and rate were saved over the first company's profile. It now writes to
the active tenant.

## Verification

- `php artisan test` — **111 passed (810 assertions)** (was 107 / 788).
- `php artisan view:cache` — all views compile.
- New tests (`TaxDeclarationTest`, 4 cases): document-date windowing, tenant isolation,
  snapshot precedence with split rates, refundable balance, real payroll withholding.

Not verified: the tax page was not opened in a browser.

## Upgrade

Upload `watheeq_live_update_v7.6.zip` over the application root. No schema change and no
SQL script are required beyond v7.5's (`database/sql/v7.5_tax_snapshots_payroll_rules.sql`).
