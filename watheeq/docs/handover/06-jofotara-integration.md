# 06 — JoFotara (ISTD e-invoicing) integration guide

**Owner:** Engineering, with the tax advisor (gate D3).

## Shape of the integration

The adapter is queue-based and resumable:

```
invoice posted → jofotara_outbox row (uuid, payload_json, status=queued)
cron: jofotara:process-outbox (every minute)
  → sign and submit → status=submitted | failed (error, attempts)
  → invoice.jofotara_status updated
```

The outbox row is the unit of idempotency: a submission is retried from the same
row, never re-created, so a timeout cannot produce two invoices at ISTD.

## Configuration

| Setting | Where | Notes |
| --- | --- | --- |
| `jofotara_client_id` | settings, encrypted | never in code, never in the repository |
| `jofotara_secret_key` | settings, encrypted | redacted in every audit row |
| endpoint / environment | settings | sandbox vs production |
| company tax number, activity code | company profile | printed on the invoice |

Credentials must be issued by ISTD to the taxpayer. The software cannot obtain
them, and the supplier must not hold them for a customer.

## What is submitted

The invoice's snapshotted values: seller and buyer tax numbers, timestamp, invoice
number, lines with quantity, unit price, discount and tax, the tax classification
and the exemption reason where one applies. Because the payload is built from the
snapshot, later edits to a tax code cannot change what was filed.

## Failure handling

| Status | Meaning | Action |
| --- | --- | --- |
| `queued` | waiting for the next cron pass | none |
| `submitted` | accepted by ISTD, reference stored | none |
| `failed` | rejected or transport error; `attempts` incremented | read the stored error, fix the data, retry |

A rejected invoice stays visible on `/jofotara` with its reason; it is never
silently dropped and never re-numbered.

## Gate D3

The point is only earned when ISTD has issued credentials **and** a real invoice
has been accepted in the sandbox (then production). Record the ISTD reference and
the date on `docs/signoffs/D03-istd-credentials.md`. Until then, the adapter is
implemented and exercised by tests but the connection is unproven.
