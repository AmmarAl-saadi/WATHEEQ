# Watheeq ERP — Release v7.8

Date: 2026-12-04
Scope: §11-05 document attachments.

## Why

The `attachments` table was created in the phase-3 schema and never read or written by any
code path. Invoices, purchase orders and project files had nowhere to be filed.

## What now exists

`App\Services\Documents\AttachmentService`:

- `store($tenantId, $type, $documentId, UploadedFile, $userId)` — MIME **whitelist**
  (PDF, JPEG/PNG/WebP, Word, Excel, CSV, plain text), 10 MB cap, filename sanitised
  (path components and control characters stripped), stored at
  `tenants/{tenant}/attachments/{type}/{id}/{uuid}.{ext}`.
- `listing($tenantId)` — newest first, tenant-scoped.
- `find($tenantId, $id)` / `absolutePath()` — another tenant's id is a 404.
- `delete($tenantId, $id)` — removes the row **and** the file.

Supported parents: invoice, purchase order, project, contact, expense, cheque. The parent
must exist **inside the tenant** before a file is accepted.

### Private by design

Attachments are confidential commercial documents, so they are written to the private
`local` disk and streamed through `GET /documents/attachments/{id}/download`, which is
gated by `accounting.view` and scoped to the tenant. There is no public `storage:link`
exposure, so an uploaded file cannot be fetched by guessing a URL.

## Routes and screen

| Route | Permission |
|---|---|
| `GET /documents/attachments` | `accounting.view` |
| `POST /documents/attachments` | `accounting.create` |
| `GET /documents/attachments/{id}/download` | `accounting.view` |
| `POST /documents/attachments/{id}/delete` | `accounting.manage` |

The screen (`erp.attachments`) shows the type/document picker, the upload form and the
existing files with download and delete actions (delete asks for confirmation).

## Verification

- `php artisan test` — **124 passed (874 assertions)** (was 118 / 851).
- `php artisan view:cache` — new view compiles; the money-precision gate still passes.
- `php artisan route:list` — 4 attachment routes, all gated.
- `AttachmentServiceTest`, 6 cases: private storage + listing isolation, blocked MIME,
  oversized file, foreign document refused, delete removes file and respects tenancy,
  path-laden filename cannot escape the tenant directory.

Not verified: the screen was not opened in a browser, and streaming a real download was not
exercised over HTTP.

## Upgrade

Upload `watheeq_live_update_v7.8.zip` and run `php artisan migrate --force` if the
`attachments` table has not been created yet. No new SQL script is required.
