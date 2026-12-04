# Watheeq ERP — Release v7.7

Date: 2026-12-04
Scope: §06-01 procurement sourcing chain — requisition → RFQ → supplier quotes → award → purchase order.

## Why

`purchase_requisitions`, `rfqs` and `supplier_quotes` existed as stubs (`number + status`
only, no reader anywhere in the app). A buyer could not raise a request, compare suppliers,
award, or produce a PO from the result — the three-way matching screen jumped straight to
`storePo` with no validation and no sourcing behind it.

## What now exists

`App\Services\Procurement\ProcurementService` — every step is transactional, tenant-scoped
and guarded by the previous state:

| Step | Method | Guard |
|---|---|---|
| Requisition | `createRequisition` | title + ≥1 valid line; line total rolled up; `PR-YYYY-NNNNNN` |
| Approve | `approveRequisition` | only `submitted` may be approved; records approver + timestamp |
| RFQ | `openRfq` | requisition must be `approved`; no duplicate RFQ; invited suppliers must belong to the tenant; `RFQ-…` |
| Quote | `recordQuote` | RFQ must be `open`; supplier must belong to the tenant; one quote per supplier per RFQ |
| Award | `award` | RFQ must be `open`; exactly one quote selected; losers deselected; `RFQ → awarded`, requisition `→ awarded` |
| Purchase order | `createPurchaseOrder` | quote must be awarded and unlinked; issues `PO-…`, links PO ↔ quote, closes RFQ, requisition `→ ordered` |

Document numbers come from the existing `DocumentNumberService`, so the chain gets
gap-free per-tenant numbering (`PR`, `RFQ`, `PO` prefixes added to the catalogue).

A requisition from another tenant is a `ModelNotFoundException` (404), never a neighbouring
company's record.

## Schema

`database/sql/v7.7_procurement_chain.sql` (idempotent MySQL 8) — guarded column adds on
`purchase_requisitions`, `rfqs`, `supplier_quotes`, `purchase_orders`; new
`purchase_requisition_lines`; inserts `purchasing.approve` and maps it to admin/accountant.
Laravel migration: `2026_12_04_090000_procurement_chain.php` (same changes, test-safe).

## Screens and routes

`GET /procurement/chain` (`purchasing.view`) renders every stage of the chain in order with
per-stage actions; `purchasing.create` raises requisitions, RFQs and quotes;
`purchasing.approve` approves, awards and issues POs.

## Verification

- `php artisan test` — **118 passed (851 assertions)** (was 111 / 810).
- `php artisan view:cache` — all views compile (new `erp.procurement.chain` included).
- `php artisan route:list` — 10 procurement routes, each behind a permission.
- `ProcurementChainTest`, 7 cases: happy path with numbering and state at every step,
  RFQ requires approval, foreign supplier refused, foreign requisition 404, duplicate quote
  refused, PO requires award and is issued once, per-tenant numbering independent.

Not verified: the new screen was not opened in a browser.

## Upgrade

Upload `watheeq_live_update_v7.7.zip`, then run `v7.7_procurement_chain.sql` in phpMyAdmin
and `php artisan migrate --force`.
