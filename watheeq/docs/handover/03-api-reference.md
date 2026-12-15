# 03 — API reference (v1)

**Owner:** Engineering. Base path: `/api/v1`. Live schema: `GET /api/v1/openapi.json`.

## Authentication

Two surfaces, deliberately separate:

| Surface | Credential | Scope |
| --- | --- | --- |
| Read endpoints (`GET`) | ERP session + permission | the signed-in user's tenant and permission |
| Write endpoints (`POST`) | `Authorization: Bearer wq_…` or `X-Api-Key` | the token's tenant, limited to its abilities |

A token is issued on **Platform → API tokens** (`POST /platform/api-tokens`). The
plaintext value is displayed once; only its SHA-256 digest is stored. Abilities
are `read` and `write`; a token without `write` receives `403`.

## Conventions

- Every response carries `tenant_id` and `correlation_id`; the same value is on
  the `X-Correlation-Id` response header and in the audit row.
- Paging: `?page=` and `?per_page=` (maximum 200). The `meta` block reports
  `page`, `per_page`, `total`, `pages`.
- Amounts are decimal strings with three decimals (JOD).
- Errors: `401 unauthenticated`, `403 forbidden`, `422 validation`/`rejected`.
  A rejected posting returns the engine's message, so the caller sees *why* the
  entry was refused rather than a generic failure.

## Read endpoints

`GET /health`, `/accounts`, `/invoices`, `/products`, `/customers`,
`/quotations`, `/sales-orders`, `/bank-transactions`, `/journals`,
`/tax-declarations`, `/payroll-runs`, `/projects`, `/fiscal-periods`,
`/jofotara-submissions`.

`/journals` accepts `?from=YYYY-MM-DD&to=YYYY-MM-DD` and embeds each entry's
lines.

## Write endpoints

### `POST /customers`

```json
{ "name": "شركة النور", "phone": "0790000000", "email": "ap@example.jo", "code": "C00123" }
```

`201` with `{ "data": { "id": 41, "name": "…" }, "tenant_id": 1 }`. `code` is
generated when omitted. `name` is required (`422` otherwise).

### `POST /journal-entries`

Headers: `Authorization`, `Content-Type: application/json`, **`Idempotency-Key`**.

```json
{
  "date": "2026-12-06",
  "narration": "Opening accrual",
  "lines": [
    { "account_code": "5020", "debit": 500.000 },
    { "account_id": 17, "credit": 500.000 }
  ]
}
```

- `201` with `{ "data": { "id": 812 }, "replayed": false }`.
- Replaying the same key returns `200` with `"replayed": true` and the original id.
- A missing key is `422 idempotency_key_required`.
- An unbalanced entry is `422 rejected` with the engine's bilingual message.
- Lines accept `account_id`, `account_code` or `role` (e.g. `receivable`).

## Webhooks (outbound)

Configured on **Settings → Webhooks**. Each delivery is signed:

```
X-Watheeq-Signature: t=1800000000,v1=<hex hmac-sha256 of "t.body">
```

Verify with `WebhookService::verify($secret, $body, $header)` — it rejects a
signature older than the tolerance window and a mismatched body. Failed
deliveries retry via `php artisan webhooks:retry --limit=50`; each attempt is a
row in `webhook_deliveries`.

## Rate limiting

Write endpoints are intended for server-to-server use. If the deployment faces
the internet directly, put `throttle:60,1` in front of `/api/v1` at the web
server; the application does not rate-limit authenticated tokens itself.
