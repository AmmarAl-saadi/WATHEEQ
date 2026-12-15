# 02 — Data dictionary (new in v9.0)

**Owner:** Engineering. All amount columns are `decimal(18,3)` (JOD, three
decimals) unless stated. All tables carry `created_at`/`updated_at`.

## Close cycle and tax (P1)

| Table | Key columns | Notes |
| --- | --- | --- |
| `recurring_templates` | `tenant_id`, `frequency`, `interval`, `day_rule`, `auto_post`, `paused_at` | one row per template |
| `recurring_template_lines` | `template_id`, `account_id`, `side`, `amount_type`, `amount`, `percentage`, `base_account_id` | the entry shape |
| `recurring_runs` | `template_id`, `period_key`, `journal_entry_id`, `status` | `unique(template_id, period_key)` is the idempotency key |
| `amortisation_schedules` | `total_amount`, `start_date`, `end_date`, `periods`, `method`, `status`, `created_by` | prepayment or deferred income |
| `amortisation_rows` | `schedule_id`, `period_key`, `amount`, `journal_entry_id`, `status` | `unique(schedule_id, period_key)` |
| `consolidation_groups` / `_members` / `_account_map` / `_runs` / `_run_lines` | `group_id`, `company_id`, `ownership_pct`, `method`, `tenant_id` | eliminations live only in run lines |
| `budgets` / `budget_lines` / `budget_controls` | `fiscal_year_id`, `version`, `status`, `period_key`, `warn_pct`, `block_pct` | draft → approved → locked |
| `budget_commitments` | `account_id`, `source_type`, `source_id`, `amount`, `status` | unique per source and account |
| `write_offs` / `write_off_lines` / `write_off_recoveries` | `customer_id`, `reason_code`, `status`, `created_by`, `approved_by` | maker-checker |
| `tax_codes.classification`, `tax_exemption_reasons`, `invoice_items.tax_reason_id`, `tax_recoverable_pct` | | classification is an enum, never free text |

## Commercial (P2)

| Table | Key columns |
| --- | --- |
| `crm_pipelines`, `crm_stages`, `crm_opportunities`, `crm_stage_history`, `crm_activities` | `stage_id`, `probability`, `is_won`, `is_lost`, `won_lost_reason` |
| `quotation_versions` | `quotation_id`, `version`, `snapshot_json`, `frozen_at` |
| `stock_reservations` | `document_type`, `document_id`, `qty`, `status` (`active`/`released`/`expired`) |
| `delivery_notes`, `debit_notes`, `debit_note_lines` | |
| `message_deliveries` | `channel`, `to_address`, `document_type`, `document_id`, `status`, `attempts`, `error` |
| `portal_tokens` | `token_hash` (SHA-256), `expires_at`, `used_at` — single use |
| `collection_cases` | `customer_id`, `owner_id`, `status` (`open`/`promised`/`broken`/`resolved`), `total_overdue`, `oldest_due_date`, `promise_date`, `promise_amount` |
| `collection_actions` | `case_id`, `kind`, `outcome`, `promise_date`, `promise_amount`, `created_by` |
| `dunning_levels` | `level`, `days_overdue`, `template_ar`, `template_en`, `active`, `unique(tenant_id, level)` |
| `dunning_issues` | `customer_id`, `level_id`, `period_key`, `amount`, `delivery_id`, `unique(tenant_id, customer_id, level_id, period_key)` |

## Operations (P3)

| Table | Notes |
| --- | --- |
| `attendance_shifts`, `attendance_imports`, `attendance_days` | punches are idempotent per device + user + timestamp |
| `asset_disposals`, `asset_impairments` | `gain_loss`, `net_book_value`, `journal_entry_id` |
| `work_orders` | `qty_planned`, `qty_completed`, `material_cost`, `labour_cost`, `overhead_cost`, `status` |
| `progress_billings` | `gross_amount`, `retention_amount`, `net_amount`, `status` |
| `product_replenishment` | `reorder_point`, `safety_stock`, `lead_time_days` |
| `pos_offline_queue` | `terminal_id`, `local_seq`, `status`, `unique(tenant_id, terminal_id, local_seq)` |

## Platform (P4)

| Table | Notes |
| --- | --- |
| `api_tokens` | `token_hash` (SHA-256), `abilities_json`, `expires_at`, `revoked_at`; the plaintext token is never stored |
| `webhook_endpoints`, `webhook_deliveries` | `secret`, `event`, `attempts`, `response_code`, `delivered_at` |
| `performance_samples` | `probe`, `ms`, `query_count`, `within_budget`, `recorded_at` |
| `system_drills` | `kind`, `rto_seconds`, `tables_checked`, `rows_checked`, `checksum`, `evidence_path` |
| `audit_logs.prev_hash`, `audit_logs.row_hash` | tamper-evident chain over the audit row's canonical fields |

## Derived, not stored

Collection case balances, budget actuals, ATP, aging, insights and the
conformance score are all recomputed from source rows. Nothing in that list is a
number a user can edit, so the reports cannot drift from the ledger.
