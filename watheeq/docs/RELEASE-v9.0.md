# Release v9.0 — Phases P0…P5

**Date:** 6 December 2026. **Baseline:** v8.6 (`bb4fd82`). **Previous:** v8.7.

This release closes every requirement the PRD enumerates and produces the
evidence pack for the ten gate-held points. It cannot close the gates: those need
a named human signature in `docs/signoffs/`.

## What shipped

| Phase | Contents | Evidence |
| --- | --- | --- |
| **P0** | CI on every push; `system:backup-drill` now copies the database, opens the copy, counts tables and rows and records the RTO in `system_drills` | `Phase4PlatformTest`, `.github/workflows/ci.yml` |
| **P1** | FR-A1…A6 — recurring journals, accruals/amortisation, consolidation, budgets with commitments, write-offs with maker-checker, tax classification and recoverability | `Phase1*Test`, `RecurringTemplateTest`, `AmortisationScheduleTest`, `ConsolidationTest`, `BudgetControlTest`, `WriteOffTest`, `TaxClassificationTest` |
| **P2** | FR-B1…B5 plus FR-D1/D2 — collections workbench with owners and promises, dunning levels with an idempotent monthly run | `Phase2*Test`, `Phase4CollectionsTest` |
| **P3** | FR-C1…C6 — attendance import, disposals, work orders, progress billing, counting and replenishment, POS offline queue, each posting through `JournalService` | `Phase3OperationalDepthTest`, `Phase3ScreensTest` |
| **P4** | FR-E1…E5, F1, F2, G1 — token-authenticated write API with idempotent postings, audit hash chain, restore drill, performance samples, variance drill-down with CSV, deterministic insights, thirteen handover documents | `Phase4PlatformTest`, `WebhookDeliveryTest` |
| **P5** | FR-G2 — posting manual, traceability matrix, recomputable score, gate register | `Phase5CertificationTest` |

## New routes

`/collections`, `/platform`, `/insights`, `/reports/budget-drilldown`,
`POST /api/v1/customers`, `POST /api/v1/journal-entries`.

## New commands

`collections:refresh`, `dunning:run`, `security:audit-integrity`,
`system:performance`, `docs:verify`, `conformance:score`. `system:backup-drill`
was rewritten to perform a real restore check.

## Upgrade

1. Deploy the files in `watheeq_live_update_v9.0_*.zip` (core, views, docs).
2. `php artisan migrate --force` — additive only; no destructive statement.
3. `php artisan config:clear && php artisan route:clear && php artisan view:clear`.
4. Add the two cron entries if not already present:
   `collections:refresh` (06:00) and `dunning:run` (06:15), plus
   `security:audit-integrity` (05:30).
5. Optional: `php artisan docs:verify` and `php artisan conformance:score`.

## Conformance

`conformance:score` prints the arithmetic: code points (90 × verified / total ×
documents / 13) plus gate points (10 × signed / 10). With every requirement
verified and no gate signed the score is **90.00**. The remaining 10 points are
held by `docs/signoffs/`, all `UNSIGNED`, and no code change can move them.

## Verification run for this release

- `php artisan test --compact` — see the release log in the handover.
- `php artisan ui:extract` — 0 missing phrases.
- `php artisan route:list` — all routes permission-gated except the documented
  public allowlist.
- `php artisan conformance:score` — prints 90.00 with 0/10 gates.
