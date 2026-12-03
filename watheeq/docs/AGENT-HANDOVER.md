# Watheeq ERP — Handover Instructions (Laravel 13 + PHP 8.3 + MySQL 8 + HostGator cPanel)

## 1. Fixed Platform Constraints (DO NOT VIOLATE)
- **Stack:** Laravel 13, PHP 8.3, MySQL 8, hosted on **HostGator cPanel** (shared hosting, no Docker, no Redis, no Supervisor, no PostgreSQL).
- **Repository:** `https://github.com/AmmarAl-saadi/WATHEEQ.git` (latest commit on `main`: see `git log -1`).
- **Git Push on Windows:** Use `git -c http.sslBackend=openssl push origin main`.
- **Deployment Rule:** `tests/` and `phpunit.xml` stay in Git/CI only and **MUST be excluded** from cPanel update zips.

## 2. Delivered so far (`v6.9` → `v7.1`)
1. **`CT-05`** — `lang/{en,ar}/{messages,nav,accounting}.php` catalogues.
2. **`CT-21`** — `ErpController` split into 5 domain traits under `app/Http/Controllers/Concerns/Erp/`.
3. **`CT-09`** — JoFotara outbox quarantines `TIMEOUT` / `UNCERTAIN` to `uncertain`.
4. **API v1 auth gate** — `/api/v1/*` data endpoints behind `WatheeqAuthMiddleware`.
5. **`CT-04` / `CT-16`** — dashboard bars are dynamic; money columns widened to 3dp.
6. **`CT-18` (v7.1)** — `app/Support/ErrorSanitizer.php`. No controller reads `$e->getMessage()` any more: domain exceptions (bilingual, written for the user) are shown, everything else is logged as `watheeq.controller_error` with `AuditService::correlationId()` and replaced by `__('messages.unexpected_error')`. `ErrorSanitizerTest` fails if a controller reintroduces a raw message.
7. **`CT-14` (v7.1)** — `.env.production` and the versioned `.env.production.example`: `APP_DEBUG=false`, `APP_TIMEZONE=Asia/Amman`, `APP_CURRENCY_DECIMALS=3`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`. `ProductionEnvHardeningTest` enforces the template.
8. **`B-05` / `CT-13` (v7.1)** — every route in `routes/web.php` carries exactly one `EnforcePermission:<module>.<action>`. The names live in `App\Services\Security\PermissionCatalogue` (53 permissions) and are seeded by `2026_12_03_140000_seed_permission_catalogue.php`. `RoutePermissionAuditTest` fails on any ungated route, any permission missing from the catalogue, and any catalogue permission that guards nothing.
9. **`CT-07` / `CT-08` (v7.1)** — `PostingService` and `JournalService` create documents as `draft`, mark them `posted` once the ledger entry exists, and reverse them through `DocumentLifecycleService::update()`; a posted document refuses every other write. `DocumentLifecycleImmutabilityTest` covers posted, reversed, draft, double-post and cross-tenant cases.
10. **`CT-19` (v7.1)** — invoices, vouchers, journals, contacts and products paginate at `config('pagination.per_page')` (25). Summary cards now use SQL aggregates, so totals stay correct when a page is shown.

## 3. What You Need to Do Next (In Priority Order)
1. **`CT-02` (2dp → 3dp display sweep):** ~126 `number_format(..., 2)` call sites still print two decimals in Blade; the schema stores three.
2. **`CT-17` (RBAC depth):** `WatheeqAuthMiddleware` still denies only the cashier role. With the route matrix in place, retire that block and grant through `role_permissions`; then set `WATHEEQ_LEGACY_RBAC_OPEN=false` once every user has a role.
3. **`W-06` (admin matrix screen):** `/admin/permissions` lists roles; add tenant/company/branch scoping.
4. **`W-24` / `GC-10` (JoFotara reconciliation):** reconcile an `uncertain` submission before resending; add the reconciliation screen (§04-05).
5. **`CT-10` / §02-04:** wire `fiscal_periods`, `YearEndCloseService` and recurring entries; the table still has no caller.
6. **§14 API depth:** expose journals, tax, banking, projects, payroll, e-invoicing; add pagination/ETag/409 contract rules.

## 4. Mandatory Delivery Steps After Making Changes
1. `cd watheeq; php artisan test` — currently **64 passed / 430 assertions**.
2. Commit and push to `main`.
3. Build `watheeq_live_update_vX.Y.zip` from `watheeq/` **excluding** `.git`, `node_modules`, `tests`, `vendor`, `phpunit.xml` and `.phpunit.result.cache`.
4. Run the idempotent MySQL 8 script in `watheeq/database/sql/` for any new/altered table, column **or catalogue row** (v7.1 ships `v7.1_permission_catalogue.sql`).
