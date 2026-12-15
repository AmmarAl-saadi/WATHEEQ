# 01 — System architecture

**Owner:** Engineering. **Scope:** the deployed Watheeq application.

## Runtime

- Laravel 13 on PHP 8.3, served by the customer's web server (cPanel or IIS).
- Database: MySQL 8, or SQLite for a single-machine install. No PostgreSQL
  features are used: no window functions, no JSONB operators, no row-level
  security.
- No Redis, Supervisor or Docker. Queues are database-backed; scheduled work is
  `php artisan` commands driven by cron (§12-01 is a recorded deviation).

## Layers

```
routes/web.php         one route per screen or action, each with EnforcePermission
app/Http/Controllers   ErpController + concern traits per domain
app/Services           the only place business rules live
  Accounting/          JournalService, PostingService, Money, PeriodGuard, AccountResolver
  Commercial/          CRM, quotations, reservations, portal
  Collections/         FR-D1 cases, FR-D2 dunning
  Operations/          attendance, assets, work orders, billing, stock
  Platform/            API tokens, audit integrity, performance, insights, documents
resources/views/erp    Blade screens, Arabic source with t() and lang/en/ui/*.php
database/migrations    additive, forward-only
```

## The ledger boundary

`JournalService::post()` is the only writer of `journal_entries`,
`journal_entry_lines` and `accounts.balance`. It:

1. asserts the period is open (`PeriodGuard`),
2. resolves each line's account (role, code or id) through `AccountResolver`,
3. converts amounts to integer fils, refusing negatives and dual-sided lines,
4. refuses an unbalanced entry,
5. is idempotent on `source_posting_key`,
6. writes an audit row inside the same transaction.

Modules never compute balances themselves. Reports read the ledger; they do not
maintain a second one.

## Tenancy

Every query in a controller or service filters on `tenant_id`; the tenant comes
from the session (`ResolvesTenant`) or, for the API, from the bearer token. Tests
assert cross-tenant isolation on the paths that expose data.

## Scheduled work

| Command | When | Purpose |
| --- | --- | --- |
| `jofotara:process-outbox` | every minute | e-invoice submission |
| `recurring:run` | 01:10 | FR-A1 templates |
| `schedules:post` | 01:20 | FR-A2 amortisation and accruals |
| `security:audit-integrity` | 05:30 | FR-E3 chain check |
| `collections:refresh` | 06:00 | FR-D1 cases and broken promises |
| `dunning:run` | 06:15 | FR-D2 notices |
| `system:performance` | Monday 05:40 | FR-E5 samples |
| `webhooks:retry` | hourly (optional) | FR-E2 retries |

Every one of them is idempotent: a double run changes nothing, so a missed cron
run is caught up by the next one instead of duplicating documents.
