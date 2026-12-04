# Watheeq ERP — Handover Instructions (Laravel 13 + PHP 8.3 + MySQL 8 + HostGator cPanel)

## 1. Fixed Platform Constraints (DO NOT VIOLATE)
- **Stack:** Laravel 13, PHP 8.3, MySQL 8, hosted on **HostGator cPanel** (shared hosting, no Docker, no Redis, no Supervisor, no PostgreSQL).
- **Repository:** `https://github.com/AmmarAl-saadi/WATHEEQ.git` (latest commit on `main`: see `git log -1`).
- **Git Push on Windows:** Use `git -c http.sslBackend=openssl push origin main`.
- **Deployment Rule:** `tests/` and `phpunit.xml` stay in Git/CI only and **MUST be excluded** from cPanel update zips.

## 2. Delivered so far (`v6.9` → `v7.2`)
1. **`CT-05`** — `lang/{en,ar}/{messages,nav,accounting}.php` catalogues.
2. **`CT-21`** — `ErpController` split into 5 domain traits under `app/Http/Controllers/Concerns/Erp/`.
3. **`CT-09`** — JoFotara outbox quarantines `TIMEOUT` / `UNCERTAIN` to `uncertain`.
4. **API v1 auth gate** — `/api/v1/*` data endpoints behind `WatheeqAuthMiddleware`.
5. **`CT-04` / `CT-16`** — dashboard bars are dynamic; money columns widened to 3dp.
6. **`CT-18`** — `app/Support/ErrorSanitizer.php`; no controller reads `$e->getMessage()`.
7. **`CT-14`** — `.env.production` + `.env.production.example` hardened.
8. **`B-05` / `CT-13`** — every route carries one `EnforcePermission:<module>.<action>` from `PermissionCatalogue` (53 names).
9. **`CT-07` / `CT-08`** — document lifecycle `draft → posted → reversed`, posted is immutable.
10. **`CT-19`** — pagination on invoices, vouchers, journals, contacts, products.
11. **`CT-02` (v7.2)** — all 124 remaining `number_format(..., 2)` money renders are now 3 decimals; `MoneyDisplayPrecisionTest` guards it.
12. **`CT-17` (v7.2)** — the cashier-only URL block is deleted from `WatheeqAuthMiddleware`; authorisation is `role_permissions` only. `database/sql/v7.2_rbac_roles_bootstrap.sql` seeds admin/accountant/cashier/viewer and assigns admins.
13. **`W-24` / §04-05 (v7.2)** — `JoFotaraService::fetchSubmissionStatus()` + `POST /jofotara/{id}/reconcile`; the hub lists `uncertain` / `dead` / `rejected` rows with a reconcile action. Resend only after a 404 confirmation.
14. **§02-04 (v7.2)** — `/fiscal-calendar`: create/close/reopen periods and close the year; `PeriodGuard` now has a writer for the table it reads.
15. **§14 (v7.2)** — `/api/v1` gains journals, tax-declarations, payroll-runs, projects, fiscal-periods, jofotara-submissions; uniform `meta` paging and `X-Correlation-Id`.
17. **§16-02 (v7.4)** — the locale is server-side: `GET /language/{ar|en}` stores it in the session, `SetLocaleMiddleware` applies it, the layout sets `lang`/`dir` from it, and the dashboard is fully translated via `lang/{en,ar}/dashboard.php`. `LocaleTest` fails on any key missing from either catalogue. The browser-only `localStorage` switcher is gone.
16. **§16-01 (v7.3)** — executive dashboard rebuilt to the visual appendix: sales, gross profit, net profit, receivables, cash and inventory cards; six-month sales series; project profitability (contract/expected/gross/margin + completion, budget consumed, cash collected); action centre (upcoming cheques, low stock, rejected invoices). Figures live in `app/Services/Reporting/DashboardMetricsService.php`.

## 3. What You Need to Do Next (In Priority Order)
1. **`CT-05` / §16-02 (bilingual depth):** the dashboard is fully translated and the layout direction follows the session locale. Remaining Arabic-only: invoices, vouchers, journals, contacts, products, accounts, reports, taxes, JoFotara, POS, HR, projects, admin and printed documents. Convert one view family at a time: add `lang/{en,ar}/<screen>.php`, replace literals with `__('<screen>.<key>')`, and add the catalogue to `LocaleTest::CATALOGUES`.
2. **§03-05 / §03-03 (tax evidence):** `tax_transactions` snapshots per issued document, input-tax recoverability flag, customs evidence store.
3. **§06-01 (procurement front end):** `purchase_requisitions`, `rfqs`, `supplier_quotes` do not exist.
4. **§09-02 (statutory payroll):** `payroll_rules` is still unread; move SSC caps and income-tax bands into the table.
5. **§07-05 (concurrency):** prove one winner when two reservations race (atomic decrement + test).
6. **§10-03 (project margin from the ledger):** `project_costs` is written by nothing.
7. **Non-code items `N-01`…`N-07`:** legal matrix, accountant sign-off, independent security review, live ISTD acceptance, stakeholder sign-off — these need people, not commits.

## 4. Mandatory Delivery Steps After Making Changes
1. `cd watheeq; php artisan test` — currently **95 passed / 748 assertions**.
2. `php artisan view:cache` then `php artisan view:clear` (catches Blade syntax errors).
3. Commit and push to `main`.
4. Build `watheeq_live_update_vX.Y.zip` from `watheeq/` **excluding** `.git`, `node_modules`, `tests`, `vendor`, `phpunit.xml`, `.phpunit.result.cache` and `.env*`.
5. Run the idempotent MySQL 8 scripts in `watheeq/database/sql/` for any new/altered table, column **or catalogue row**.

## 5. Known Deployment Notes
- The zip deliberately **excludes `.env`**; the live file's DB credentials and `APP_KEY` must not be overwritten.
- `storage/` directory entries are included explicitly; the update adds no compiled views.
- v7.2 needs `database/sql/v7.2_rbac_roles_bootstrap.sql` before `WATHEEQ_LEGACY_RBAC_OPEN=false`, otherwise accounts with no role lose every screen.
