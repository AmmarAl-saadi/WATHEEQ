-- Watheeq ERP v7.5 — idempotent schema for cPanel (MySQL 8)
-- Safe to run more than once. Run AFTER the v7.4 update and BEFORE uploading code
-- that reads these tables (the app also tolerates their absence, never blocking a post).

CREATE TABLE IF NOT EXISTS `tax_snapshots` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` BIGINT UNSIGNED NOT NULL DEFAULT 1,
  `document_type` VARCHAR(40) NOT NULL,
  `document_id` BIGINT UNSIGNED NOT NULL,
  `tax_rule_id` BIGINT UNSIGNED NULL,
  `tax_code` VARCHAR(30) NOT NULL,
  `category` VARCHAR(30) NOT NULL DEFAULT 'standard',
  `rate` DECIMAL(8,4) NOT NULL DEFAULT 0,
  `taxable_base` DECIMAL(15,3) NOT NULL DEFAULT 0,
  `tax_amount` DECIMAL(15,3) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  KEY `tax_snapshots_tenant_id_index` (`tenant_id`),
  KEY `tax_snapshots_document_type_index` (`document_type`),
  KEY `tax_snapshots_document_id_index` (`document_id`),
  KEY `tax_snapshots_document_lookup` (`tenant_id`, `document_type`, `document_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payroll_rules` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` BIGINT UNSIGNED NOT NULL DEFAULT 1,
  `rule_name` VARCHAR(120) NOT NULL,
  `employee_ssc_pct` DECIMAL(6,3) NOT NULL DEFAULT 0,
  `employer_ssc_pct` DECIMAL(6,3) NOT NULL DEFAULT 0,
  `ssc_cap` DECIMAL(15,3) NULL,
  `effective_from` DATE NOT NULL,
  `effective_to` DATE NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  KEY `payroll_rules_tenant_id_index` (`tenant_id`),
  KEY `payroll_rules_effective_lookup` (`tenant_id`, `is_active`, `effective_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Project costs are posted to the ledger; keep the link indexed so project margin
-- can be reconciled back to journal entries quickly.
ALTER TABLE `project_costs`
  ADD COLUMN IF NOT EXISTS `journal_entry_id` BIGINT UNSIGNED NULL;

-- (MySQL 8.0.19+ supports ADD COLUMN IF NOT EXISTS; older 8.0 builds: run once only.)
