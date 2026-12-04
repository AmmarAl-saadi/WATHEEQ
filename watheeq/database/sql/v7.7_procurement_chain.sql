-- =====================================================================
-- WATHEEQ ERP — v7.7 procurement chain (§06-01)
-- MySQL 8 / MariaDB 10.4+  ·  Idempotent: safe to run more than once.
--
-- Adds the columns the requisition → RFQ → quote → award → PO chain needs,
-- creates purchase_requisition_lines, and registers `purchasing.approve`
-- (route gate for approving a requisition, awarding a quote and issuing a PO).
--
-- Run in phpMyAdmin / `mysql` against the application database, then:
--   php artisan migrate --force   (records the matching Laravel migration)
--   php artisan config:clear
-- =====================================================================

-- ── 1. purchase_requisitions ─────────────────────────────────────────
SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'purchase_requisitions' AND column_name = 'title') = 0,
  'ALTER TABLE `purchase_requisitions` ADD COLUMN `title` VARCHAR(180) NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'purchase_requisitions' AND column_name = 'description') = 0,
  'ALTER TABLE `purchase_requisitions` ADD COLUMN `description` TEXT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'purchase_requisitions' AND column_name = 'needed_by') = 0,
  'ALTER TABLE `purchase_requisitions` ADD COLUMN `needed_by` DATE NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'purchase_requisitions' AND column_name = 'estimated_total') = 0,
  'ALTER TABLE `purchase_requisitions` ADD COLUMN `estimated_total` DECIMAL(15,3) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'purchase_requisitions' AND column_name = 'approved_by') = 0,
  'ALTER TABLE `purchase_requisitions` ADD COLUMN `approved_by` BIGINT UNSIGNED NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'purchase_requisitions' AND column_name = 'approved_at') = 0,
  'ALTER TABLE `purchase_requisitions` ADD COLUMN `approved_at` TIMESTAMP NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ── 2. purchase_requisition_lines (new) ──────────────────────────────
CREATE TABLE IF NOT EXISTS `purchase_requisition_lines` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` BIGINT UNSIGNED NOT NULL DEFAULT 1,
  `requisition_id` BIGINT UNSIGNED NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `qty` DECIMAL(15,3) NOT NULL DEFAULT 1,
  `unit_price` DECIMAL(15,3) NOT NULL DEFAULT 0,
  `line_total` DECIMAL(15,3) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  KEY `prl_tenant_idx` (`tenant_id`),
  KEY `prl_req_idx` (`requisition_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 3. rfqs ──────────────────────────────────────────────────────────
SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'rfqs' AND column_name = 'due_date') = 0,
  'ALTER TABLE `rfqs` ADD COLUMN `due_date` DATE NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'rfqs' AND column_name = 'invited_suppliers') = 0,
  'ALTER TABLE `rfqs` ADD COLUMN `invited_suppliers` JSON NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'rfqs' AND column_name = 'awarded_quote_id') = 0,
  'ALTER TABLE `rfqs` ADD COLUMN `awarded_quote_id` BIGINT UNSIGNED NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'rfqs' AND column_name = 'notes') = 0,
  'ALTER TABLE `rfqs` ADD COLUMN `notes` TEXT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ── 4. supplier_quotes ───────────────────────────────────────────────
SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'supplier_quotes' AND column_name = 'lead_days') = 0,
  'ALTER TABLE `supplier_quotes` ADD COLUMN `lead_days` INT UNSIGNED NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'supplier_quotes' AND column_name = 'notes') = 0,
  'ALTER TABLE `supplier_quotes` ADD COLUMN `notes` TEXT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'supplier_quotes' AND column_name = 'purchase_order_id') = 0,
  'ALTER TABLE `supplier_quotes` ADD COLUMN `purchase_order_id` BIGINT UNSIGNED NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ── 5. purchase_orders ───────────────────────────────────────────────
SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'purchase_orders' AND column_name = 'requisition_id') = 0,
  'ALTER TABLE `purchase_orders` ADD COLUMN `requisition_id` BIGINT UNSIGNED NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'purchase_orders' AND column_name = 'quote_id') = 0,
  'ALTER TABLE `purchase_orders` ADD COLUMN `quote_id` BIGINT UNSIGNED NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ── 6. purchasing.approve ────────────────────────────────────────────
INSERT INTO `permissions` (`name`, `module`, `label`, `created_at`, `updated_at`)
VALUES ('purchasing.approve', 'purchasing', 'اعتماد المشتريات والترسية / Approve purchasing', NOW(), NOW())
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`), `updated_at` = NOW();

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
JOIN `permissions` p ON p.`name` = 'purchasing.approve'
WHERE r.`name` IN ('admin', 'accountant');

-- ── 7. Optional: seed document_sequences for the chain prefixes ───────
-- The service creates the row on the first document; nothing to do here.

SELECT 'v7.7 procurement chain applied' AS status;
