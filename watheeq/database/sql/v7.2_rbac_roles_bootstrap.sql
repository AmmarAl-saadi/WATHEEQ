-- =====================================================================
-- WATHEEQ ERP — v7.2 RBAC role bootstrap (CT-17)
-- MySQL 8 / MariaDB 10.4+  ·  Idempotent: safe to run more than once.
--
-- Why: routes are gated by EnforcePermission against `role_permissions`.
-- Until now, accounts with no role assignment were let through by the
-- legacy bridge (config/permissions.php `legacy_unassigned_users_open`).
-- This script creates the four standard roles, maps the v7.1 permission
-- catalogue onto them, and assigns the admin role to every existing
-- super-admin so the bridge can be switched off without locking anyone out.
--
-- Schema reference: roles(tenant_id, name, label),
-- role_permissions(role_id, permission_id),
-- user_roles(tenant_id, user_id, role_id).
--
-- AFTER RUNNING:
--   1. Review Admin -> Permissions and adjust the mappings per tenant.
--   2. Set WATHEEQ_LEGACY_RBAC_OPEN=false in .env and run `php artisan config:clear`.
-- =====================================================================

SET @tenant := 1;

-- 1. Roles (unique per tenant + name)
INSERT INTO roles (tenant_id, name, label, created_at, updated_at)
VALUES
  (@tenant, 'admin',      'مدير النظام — كل الصلاحيات', NOW(), NOW()),
  (@tenant, 'accountant', 'محاسب — الترحيل والتقارير',  NOW(), NOW()),
  (@tenant, 'cashier',    'كاشير — نقاط البيع فقط',      NOW(), NOW()),
  (@tenant, 'viewer',     'مطّلع — قراءة فقط',           NOW(), NOW())
ON DUPLICATE KEY UPDATE label = VALUES(label), updated_at = VALUES(updated_at);

-- 2. Map permissions. admin gets everything; the rest get an explicit set.
--    (DELETE first so re-running cannot leave stale grants.)
DELETE rp FROM role_permissions rp
JOIN roles r ON r.id = rp.role_id
WHERE r.tenant_id = @tenant
  AND r.name IN ('admin', 'accountant', 'cashier', 'viewer');

-- admin: every catalogue permission
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON 1 = 1
WHERE r.tenant_id = @tenant AND r.name = 'admin';

-- accountant: accounting, invoicing, taxes, reports, contacts, inventory read
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.name IN (
  'dashboard.view',
  'definitions.view', 'definitions.manage',
  'accounting.view', 'accounting.create', 'accounting.manage', 'accounting.reverse',
  'invoicing.view', 'invoicing.create', 'invoicing.reverse',
  'contacts.view', 'contacts.manage',
  'inventory.view',
  'cheques.view', 'cheques.manage',
  'expenses.view', 'expenses.create',
  'taxes.view', 'taxes.manage',
  'jofotara.view', 'jofotara.submit',
  'reports.view', 'reports.export'
)
WHERE r.tenant_id = @tenant AND r.name = 'accountant';

-- cashier: POS + read-only products/contacts
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.name IN (
  'dashboard.view',
  'pos.view', 'pos.manage',
  'inventory.view',
  'contacts.view',
  'invoicing.view'
)
WHERE r.tenant_id = @tenant AND r.name = 'cashier';

-- viewer: read-only across the operational screens
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.name LIKE '%.view'
WHERE r.tenant_id = @tenant AND r.name = 'viewer';

-- 3. Assign the admin role to every existing super-admin user.
INSERT INTO user_roles (tenant_id, user_id, role_id)
SELECT @tenant, u.id, r.id
FROM users u
JOIN roles r ON r.tenant_id = @tenant AND r.name = 'admin'
WHERE u.role = 'admin'
ON DUPLICATE KEY UPDATE role_id = VALUES(role_id);

-- 4. Verification: how many permissions each role ended up with.
SELECT r.name AS role_name, COUNT(rp.permission_id) AS permission_count
FROM roles r
LEFT JOIN role_permissions rp ON rp.role_id = r.id
WHERE r.tenant_id = @tenant
GROUP BY r.id, r.name
ORDER BY r.name;
