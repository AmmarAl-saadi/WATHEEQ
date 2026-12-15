# Traceability matrix — PRD-003

Recomputed at every release by `php artisan conformance:score`. A row says
**Verified** only when the behaviour is implemented, exercised by the named test,
bilingual and gate-clear; anything else stays **Partial** or **Open** and its
points stay in residual.

> Count note: PRD-003 §3.1 says "26 requirements" and §6 enumerates 17 of them
> (FR-A1…C6). The release train in §5 additionally names FR-D1, FR-D2, FR-E1…E5,
> FR-F1, FR-F2, FR-G1 and FR-G2, which this supplement enumerates individually —
> 28 identifiers in total. The score in `conformance:score` divides by the number
> of rows here, so the arithmetic is visible rather than assumed.

| ID | Requirement | Code | Test | Status |
| --- | --- | --- | --- | --- |
| FR-A1 | Recurring journal templates | `RecurringJournalService`, `/recurring-journals` | `RecurringTemplateTest`, `Phase1ScreensTest` | Verified |
| FR-A2 | Accruals and prepayment amortisation | `AmortisationService`, `/amortisation` | `AmortisationScheduleTest`, `Phase1CloseCycleAndTaxTest` | Verified |
| FR-A3 | Consolidation and intercompany eliminations | `ConsolidationService`, `/consolidation` | `ConsolidationTest` | Verified |
| FR-A4 | Budgets and budget-vs-actual | `BudgetService`, `/budgets` | `BudgetControlTest` | Verified |
| FR-A5 | Write-offs with approval | `WriteOffService`, `/write-offs` | `WriteOffTest` | Verified |
| FR-A6 | Tax classification and input-tax recoverability | `TaxClassificationService`, `/tax-classification` | `TaxClassificationTest` | Verified |
| FR-B1 | CRM opportunities and pipeline | `CrmPipelineService`, `/crm/pipeline` | `CrmPipelineTest` | Verified |
| FR-B2 | Quotation versions, price lists, recurring contracts | `SalesCommercialService`, `/commercial` | `QuotationVersionTest` | Verified |
| FR-B3 | Debit notes and settlement reconciliation | `SalesCommercialService`, `/commercial` | `DebitNoteTest` | Verified |
| FR-B4 | Reservations, partial delivery, delivery notes | `SalesCommercialService`, `/commercial` | `ReservationTest` | Verified |
| FR-B5 | Customer communication and portal | `CustomerPortalService`, `/customer-portal`, `/portal/{token}` | `PortalAccessTest` | Verified |
| FR-C1 | Biometric attendance import | `Operations/OperationalDepthService`, `/operations` | `AttendanceImportTest` | Verified |
| FR-C2 | Fixed-asset lifecycle beyond depreciation | `OperationalDepthService`, `/operations` | `AssetDisposalTest` | Verified |
| FR-C3 | Manufacturing work orders and absorption | `OperationalDepthService`, `/operations` | `WorkOrderTest` | Verified |
| FR-C4 | Project progress billing, retention, revenue recognition | `OperationalDepthService`, `/operations` | `ProgressBillingTest` | Verified |
| FR-C5 | Counting modes and replenishment | `/operations`, `ProductReplenishment` | `CycleCountTest`, `Phase3OperationalDepthTest` | Verified |
| FR-C6 | POS offline policy and e-commerce depth | `pos_offline_queue`, `/operations` | `PosOfflineQueueTest` | Verified |
| FR-D1 | Collections workbench: ownership and promises | `Collections/CollectionsService`, `/collections` | `Phase4CollectionsTest` | Verified |
| FR-D2 | Dunning levels and reminder scheduling | `Collections/DunningService`, `dunning:run` | `Phase4CollectionsTest` | Verified |
| FR-E1 | API write surface with scoped tokens | `Platform/ApiWriteService`, `ApiTokenMiddleware` | `Phase4PlatformTest` | Verified |
| FR-E2 | Signed webhooks with retries | `Integration/WebhookService` | `WebhookDeliveryTest` | Verified |
| FR-E3 | Audit log integrity chain | `Platform/AuditIntegrityService`, `security:audit-integrity` | `Phase4PlatformTest` | Verified |
| FR-E4 | Backup and restore drill with recorded RTO | `system:backup-drill`, `system_drills` | `Phase4PlatformTest` | Verified |
| FR-E5 | Performance evidence per read path | `Platform/PerformanceProbe`, `system:performance` | `Phase4PlatformTest` | Verified |
| FR-F1 | Report drill-down and CSV export | `ErpController::budgetDrilldown`, `/reports/budget-drilldown` | `Phase4PlatformTest` | Verified |
| FR-F2 | Dashboard depth and deterministic insights | `Platform/InsightService`, `/insights` | `Phase4PlatformTest` | Verified |
| FR-G1 | The thirteen §8 documents | `docs/handover/*`, `docs/POSTING-MANUAL.md` | `Phase5CertificationTest` | Verified |
| FR-G2 | Posting manual and recomputable score | `docs/POSTING-MANUAL.md`, `conformance:score` | `Phase5CertificationTest` | Verified |

## Gate-held points

The ten points in §9 are not requirements and do not appear above. They are held
by `docs/signoffs/` and remain withheld until each row is signed:

| Gate | Held by | Status |
| --- | --- | --- |
| D1 | Lead accountant | UNSIGNED |
| D2 | Tax advisor | UNSIGNED |
| D3 | Tax advisor + ISTD | UNSIGNED |
| D4 | Tax advisor | UNSIGNED |
| D5 | HR + accountant | UNSIGNED |
| D6 | Lead accountant | UNSIGNED |
| D7 | Lead accountant | UNSIGNED |
| D8 | Security reviewer | UNSIGNED |
| D9 | Operations lead | UNSIGNED |
| D10 | Lead accountant | UNSIGNED |
