# Release v7.1 — correctness, permissions and evidence

**Date** 3 December 2026 · **Base** v7.0 (`29c898b`) · **Suite** 64 passed / 430 assertions

| Work order | Clause | Change | Test that fails if it is removed |
|---|---|---|---|
| `CT-18` | §15-02 | `App\Support\ErrorSanitizer` replaces all 20 raw `$e->getMessage()` renders in the controller traits with a logged, correlation-id'd, bilingual safe message. | `ErrorSanitizerTest` (incl. a static scan of `app/Http/Controllers`) |
| `CT-14` | §15-02 | `.env.production` + versioned `.env.production.example`: debug off, Asia/Amman, 3dp currency, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`. | `ProductionEnvHardeningTest` |
| `B-05` / `CT-13` | §15-01 | Every route carries exactly one `EnforcePermission:<module>.<action>`; 53-name catalogue in `PermissionCatalogue`; seeded by migration + `database/sql/v7.1_permission_catalogue.sql`. | `RoutePermissionAuditTest` (3 cases) |
| `CT-07` / `CT-08` | §02-02 | Documents are created `draft`, marked `posted` after the ledger entry, and reversed through the guarded `DocumentLifecycleService::update()`. Posted documents are immutable. | `DocumentLifecycleImmutabilityTest` (6 cases) |
| `CT-19` | §16-02 / §02-05 | Invoices, vouchers, journal entries, contacts and products paginate; summary cards use SQL aggregates so totals are not page-scoped. | `ConfigAndPaginationTest` |

## Operational notes

1. Run `database/sql/v7.1_permission_catalogue.sql` once in phpMyAdmin (idempotent, `ON DUPLICATE KEY UPDATE`).
2. `WATHEEQ_LEGACY_RBAC_OPEN` (default `true`) keeps module-level access for accounts that have never been assigned a role. Set it to `false` after the admin matrix is populated.
3. The contacts list used to read every tenant's contacts; it is now tenant-scoped (the pagination work touched that query).
4. The manufacturing BOM screen is now `erp.manufacturing.bom`; the production voucher screen keeps `erp.manufacturing`, so the duplicate route name is gone.

## Not covered by this release

- The 2dp/3dp display sweep (`CT-02`) — ~126 call sites in Blade.
- Role-wide RBAC depth (`CT-17`): `WatheeqAuthMiddleware` still special-cases the cashier role.
- JoFotara `uncertain` reconciliation (`W-24`, §04-05).
- `fiscal_periods`, `YearEndCloseService` and the remaining orphan services (§14.2 of the gap report).
