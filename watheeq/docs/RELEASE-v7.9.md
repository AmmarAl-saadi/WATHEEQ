# Watheeq ERP — Release v7.9

**Date** 4 December 2026 · **Commit** v7.9 · **Tests** 157 passed (986 assertions)

This release closes the four remaining code-level gaps in the specification:
serial-level stock (§07-01), the missing financial statements (§02-05),
legal companies/branches with effective-dated FX (§13-01) and signed outbound
webhooks (§14-04).

---

## §07-01 — Serial numbers (IMEI / SN) are now stock

`App\Services\Inventory\SerialNumberService`

| Behaviour | Detail |
|---|---|
| Register | Accepts a comma/newline list, trims, de-duplicates, rejects >100 chars. Re-registering the same serial for the same product is a no-op; the same serial for a **different** product is refused, because one serial is one piece of stock. |
| Issue | Sale of a serial-tracked product consumes the oldest `available` rows, or exactly the serials the operator scanned. Fewer available than sold → `AccountingException` with both numbers, and the sale is rolled back. |
| Quantity | Serial stock is discrete: a fractional quantity is refused rather than silently rounded. |
| Release | Reversing an invoice returns **the same** serials to `available` and clears the reference. |
| Scope | Every query is scoped by `tenant_id`; the same serial may exist in two tenants. |

Wiring: `PostingService::createInvoice()` issues on sale and registers the
serials supplied with a purchase line; `reverseInvoice()` releases. Nothing is
issued for products that carry no serial rows, so existing invoices are
unaffected.

Screen: `/serials` (inventory.view) with totals, filters by status/product/serial
and a registration form (inventory.manage).

## §02-05 — Financial statements from the ledger

`App\Services\Accounting\FinancialStatementService` derives everything from
posted `journal_entry_lines`, never from the cached `accounts.balance`, so a
back-dated entry lands in the right period.

- **Balance sheet** `/reports/balance-sheet` — assets, liabilities, equity plus
  the current **unclosed** period profit, and an explicit `balanced` flag with
  the unexplained difference when it is not zero.
- **Income statement** `/reports/income-statement` — revenue vs expenses and net
  result for a window.
- **Cash flow** `/reports/cash-flow` — opening cash, then movements that
  actually touched a cash/bank account (resolved through the posting roles
  `cash`, `bank`, `cheques_in`), classified operating / investing / financing by
  the source document, with closing cash.

## §13-01 — Companies, branches and exchange rates

- `companies` and `branches` tables; the tenant's first company is seeded from
  the tenant record (`ensureDefaultCompany`).
- `ExchangeRateService` stores rates with `effective_from`; a document uses the
  rate effective **on its own date**. A historical rate cannot be rewritten —
  recording a different value for the same date is refused and the operator is
  told to record a later date. The base currency is always 1.
- Screen: `/companies` — companies, branches, FX history and a save form.

## §14-04 — Signed outbound webhooks

- `X-Watheeq-Signature: t=<unix>,v1=<hmac-sha256>` over `<t>.<raw body>`,
  verified with `hash_equals` and a ±300 s replay window.
- `webhook_endpoints` (events subscription, secret ≥ 24 chars) and
  `webhook_deliveries` (status, attempts, response code, error, delivered_at).
- Delivery never throws into the caller; failures are logged with the response
  body. `php artisan webhooks:retry` resends `pending`/`failed` rows within a
  5-attempt budget — suitable for cPanel cron, no queue worker required.
- Screen: `/webhooks` — endpoints, last 50 deliveries, a signed test event, and
  enable/disable.

## Upgrade

1. Run `database/sql/v7.9_serials_corporate_webhooks.sql` (idempotent, MySQL 8).
2. Upload the code.
3. `php artisan migrate --force` (the migration is guarded and safe to re-run).
4. Optional cron: `* * * * * php /path/artisan webhooks:retry --limit=50`.

## Tests added

`SerialNumberServiceTest` (10), `FinancialStatementTest` (5),
`ExchangeRateTest` (8), `WebhookDeliveryTest` (8).

## Still outstanding (non-code)

`N-01`…`N-07` — signed legal/fiscal matrix, accountant sign-off, independent
security review, live ISTD acceptance and stakeholder sign-off — require named
humans and cannot be produced by code.
