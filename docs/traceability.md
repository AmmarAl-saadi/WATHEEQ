# WATHEEQ ERP — Traceability Register (`W-07`)

Single source of truth for spec conformance (`GAP-REPORT-100.md` §12).
Status legend: `0` = missing · `½` = implemented, no automated test · `✓` = verified by automated test.

| Clause | Requirement (short) | Status | Test | File / Evidence |
|---|---|---|---|---|
| 01-04 | Operating timezone is `Asia/Amman` | ✓ | `test_operating_timezone_is_asia_amman` | `config/app.php`, `tests/Unit/Phase0BlockersTest.php` |
| 02-01 | Double-entry balanced journal | ✓ | `test_gc01_sale_of_1000_jod_plus_16_percent_tax_balances`, `test_gc03_unbalanced_journal_is_rejected` | `app/Services/Accounting/JournalService.php`, `tests/Unit/GoldenCasesTest.php` |
| 02-02 | Document lifecycle & maker-checker | ✓ | `test_maker_checker_rejects_self_approval` | `app/Services/Accounting/ApprovalService.php`, `tests/Unit/Phase1FinancialCoreTest.php` |
| 02-04 | Closed period rejection | ✓ | `test_gc04_posting_into_closed_period_is_rejected` | `app/Services/Accounting/PeriodGuard.php`, `tests/Unit/LedgerAndIsolationTest.php` |
| 03-01 | Effective-dated tax rules | ✓ | `test_effective_dated_tax_rule_resolves_historically` | `app/Services/Accounting/TaxEngineService.php`, `tests/Unit/Phase1FinancialCoreTest.php` |
| 03-02 | Inclusive 16% tax extraction | ✓ | `test_gc02_inclusive_price_116_at_16_percent_gives_base_100_and_tax_16` | `tests/Unit/GoldenCasesTest.php` |
| 04-04 | JoFotara outbox relay state machine | ✓ | `test_outbox_marks_item_accepted_after_successful_submission` | `app/Console/Commands/ProcessJoFotaraOutbox.php`, `tests/Unit/DocumentLifecycleAndOutboxTest.php` |
| 07-03 | FIFO valuation layers | ✓ | `test_fifo_consumes_oldest_layer_first` | `app/Services/Accounting/FifoInventoryService.php`, `tests/Unit/Phase2SupplyChainTest.php` |
| 12-01 | Platform ratified (`ADR-001`) | ✓ | `docs/adr/ADR-001-platform.md` | `docs/adr/ADR-001-platform.md` |
| 13-05 | Real migrations build schema | ✓ | `test_real_migrations_create_core_and_lifecycle_tables` | `tests/Feature/SchemaMigrationsTest.php` |
| 15-01 | RBAC & tenant isolation | ✓ | `test_gc11_rbac_permission_and_tenant_isolation` | `app/Services/Security/PermissionService.php`, `tests/Unit/LedgerAndIsolationTest.php` |
| 15-02 | Public audit script removed | ✓ | `test_public_live_audit_script_is_removed` | `tests/Unit/Phase0BlockersTest.php` |
| 16-04 | AI read-only SQL guard & redaction | ✓ | `test_ai_guard_blocks_write_sql_and_allows_select` | `app/Services/Security/AiReadOnlyGuardService.php`, `tests/Unit/Phase4P1AndAiTest.php` |
