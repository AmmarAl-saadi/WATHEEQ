<?php

namespace App\Services\Platform;

use App\Services\Accounting\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Portable, Tenant-Isolated Backup & Cross-Laptop / Cross-Server Restore Engine.
 *
 * - Exports ONLY rows belonging to the active tenant (`WHERE tenant_id = $tenantId`)
 *   plus strictly scoped child rows (invoice_items, journal_entry_lines, payroll_run_lines, etc.).
 * - Never includes any other company's data, sessions, cache, or platform super-admin accounts.
 * - Works identically across MySQL and SQLite, and remaps IDs cleanly on restore so a company
 *   can export on Laptop A / Cloud and import on Laptop B / another server with zero ID collisions.
 */
class TenantBackupService
{
    /**
     * Ordered parent tables (all scoped strictly by `tenant_id`).
     * Order respects parent -> child dependency so FK remapping works seamlessly.
     *
     * @return array<int,string>
     */
    private static function tenantTables(): array
    {
        return [
            'currencies',
            'cost_centers',
            'fiscal_years',
            'fiscal_periods',
            'accounts',
            'posting_rules',
            'tax_codes',
            'tax_rules',
            'tax_exemption_reasons',
            'contacts',
            'products',
            'batches',
            'serial_numbers',
            'valuation_layers',
            'journal_entries',
            'invoices',
            'vouchers',
            'cheques',
            'cheque_movements',
            'expenses',
            'fixed_assets',
            'asset_depreciation_runs',
            'dispatches',
            'stock_movements',
            'stocktakes',
            'purchase_orders',
            'goods_receipt_notes',
            'employees',
            'employee_leaves',
            'employee_vouchers',
            'employee_terminations',
            'payroll_rules',
            'payroll_runs',
            'hr_settings',
            'hotel_rooms',
            'hotel_bookings',
            'pos_campaigns',
            'pos_tables',
            'pos_shifts',
            'projects',
            'project_boq_items',
            'project_tasks',
            'project_costs',
            'crm_leads',
            'field_service_orders',
            'landed_costs',
            'tax_snapshots',
            'tax_declarations',
            'bank_accounts',
            'bank_reconciliations',
            'bank_transactions',
            'phonebook',
            'notepad_notes',
            'system_preferences',
            'document_sequences',
            'quotations',
            'sales_orders',
            'customer_credit_notes',
            'budgets',
        ];
    }

    /**
     * Child tables linked by parent FK (no `tenant_id` column of their own).
     * Map: child_table => [parent_table, parent_fk_column]
     *
     * @return array<string, array{0:string,1:string}>
     */
    private static function childTables(): array
    {
        return [
            'journal_entry_lines' => ['journal_entries', 'journal_entry_id'],
            'invoice_items' => ['invoices', 'invoice_id'],
            'voucher_cheques' => ['vouchers', 'voucher_id'],
            'payroll_run_lines' => ['payroll_runs', 'payroll_run_id'],
            'budget_lines' => ['budgets', 'budget_id'],
        ];
    }

    /**
     * Columns that reference another table's ID (for clean cross-laptop/cross-tenant ID remapping).
     *
     * @return array<string, array<string, string>>
     */
    private static function fkRemapRules(): array
    {
        return [
            'fiscal_periods' => ['fiscal_year_id' => 'fiscal_years'],
            'accounts' => ['parent_id' => 'accounts'],
            'tax_rules' => ['tax_code_id' => 'tax_codes'],
            'batches' => ['product_id' => 'products'],
            'serial_numbers' => ['product_id' => 'products'],
            'valuation_layers' => ['product_id' => 'products'],
            'invoices' => ['contact_id' => 'contacts'],
            'invoice_items' => ['invoice_id' => 'invoices', 'product_id' => 'products'],
            'journal_entries' => ['reversal_of_id' => 'journal_entries', 'accrual_of_id' => 'journal_entries'],
            'journal_entry_lines' => [
                'journal_entry_id' => 'journal_entries',
                'account_id' => 'accounts',
                'cost_center_id' => 'cost_centers',
            ],
            'voucher_cheques' => ['voucher_id' => 'vouchers'],
            'cheque_movements' => ['cheque_id' => 'cheques', 'journal_entry_id' => 'journal_entries'],
            'expenses' => ['cost_center_id' => 'cost_centers'],
            'stock_movements' => ['product_id' => 'products'],
            'stocktakes' => ['journal_entry_id' => 'journal_entries'],
            'goods_receipt_notes' => ['purchase_order_id' => 'purchase_orders', 'supplier_id' => 'contacts'],
            'purchase_orders' => ['supplier_id' => 'contacts'],
            'employee_leaves' => ['employee_id' => 'employees'],
            'employee_vouchers' => ['employee_id' => 'employees'],
            'employee_terminations' => ['employee_id' => 'employees'],
            'payroll_runs' => ['journal_entry_id' => 'journal_entries'],
            'payroll_run_lines' => ['payroll_run_id' => 'payroll_runs', 'employee_id' => 'employees'],
            'hotel_bookings' => ['room_id' => 'hotel_rooms'],
            'projects' => ['customer_id' => 'contacts'],
            'project_boq_items' => ['project_id' => 'projects'],
            'project_tasks' => ['project_id' => 'projects'],
            'project_costs' => ['project_id' => 'projects', 'journal_entry_id' => 'journal_entries'],
            'bank_accounts' => ['account_id' => 'accounts'],
            'bank_reconciliations' => ['account_id' => 'accounts'],
            'bank_transactions' => ['bank_account_id' => 'bank_accounts'],
            'quotations' => ['customer_id' => 'contacts'],
            'sales_orders' => ['quotation_id' => 'quotations', 'customer_id' => 'contacts'],
            'customer_credit_notes' => ['invoice_id' => 'invoices', 'customer_id' => 'contacts', 'journal_entry_id' => 'journal_entries'],
            'budgets' => ['fiscal_year_id' => 'fiscal_years'],
            'budget_lines' => ['budget_id' => 'budgets', 'account_id' => 'accounts'],
        ];
    }

    /**
     * Columns whose FK reference is required (row is skipped/rejected if old ID is missing from $idMap).
     * Every other FK in fkRemapRules() is nulled when unmapped — raw cross-tenant IDs are NEVER retained.
     *
     * @return array<string, array<int, string>>
     */
    private static function requiredFkColumns(): array
    {
        return [
            'fiscal_periods' => ['fiscal_year_id'],
            'tax_rules' => ['tax_code_id'],
            'batches' => ['product_id'],
            'serial_numbers' => ['product_id'],
            'valuation_layers' => ['product_id'],
            'invoice_items' => ['invoice_id'],
            'journal_entry_lines' => ['journal_entry_id', 'account_id'],
            'voucher_cheques' => ['voucher_id'],
            'cheque_movements' => ['cheque_id'],
            'stock_movements' => ['product_id'],
            'employee_leaves' => ['employee_id'],
            'employee_vouchers' => ['employee_id'],
            'employee_terminations' => ['employee_id'],
            'payroll_run_lines' => ['payroll_run_id', 'employee_id'],
            'hotel_bookings' => ['room_id'],
            'project_boq_items' => ['project_id'],
            'project_tasks' => ['project_id'],
            'project_costs' => ['project_id'],
            'bank_transactions' => ['bank_account_id'],
            'budget_lines' => ['budget_id', 'account_id'],
        ];
    }

    private static function signingKey(): string
    {
        $key = (string) config('app.key', '');
        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            if ($decoded !== false && $decoded !== '') {
                return $decoded;
            }
        }

        return $key;
    }

    /**
     * Build a complete, signed JSON backup containing ONLY `$tenantId`'s data.
     *
     * @return array{filename:string,json:string,tables_count:int,rows_count:int}
     */
    public static function exportTenant(int $tenantId): array
    {
        $tenant = DB::table('tenants')->where('id', $tenantId)->first();
        if (!$tenant) {
            throw new \RuntimeException('Tenant not found.');
        }

        $tablesData = [];
        $parentIds = [];
        $totalRows = 0;

        foreach (self::tenantTables() as $table) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'tenant_id')) {
                continue;
            }
            $rows = DB::table($table)->where('tenant_id', $tenantId)->orderBy('id')->get();
            $arr = $rows->map(fn ($r) => (array) $r)->all();
            $tablesData[$table] = $arr;
            $parentIds[$table] = $rows->pluck('id')->all();
            $totalRows += count($arr);
        }

        $childData = [];
        foreach (self::childTables() as $child => [$parent, $fk]) {
            if (!Schema::hasTable($child) || empty($parentIds[$parent])) {
                continue;
            }
            $rows = DB::table($child)->whereIn($fk, $parentIds[$parent])->orderBy('id')->get();
            $arr = $rows->map(fn ($r) => (array) $r)->all();
            $childData[$child] = $arr;
            $totalRows += count($arr);
        }

        $profile = (array) $tenant;
        unset($profile['jofotara_secret_key']); // Never export raw secret in portable backups unless needed

        $corePayload = [
            'format' => 'watheeq_tenant_backup_v1',
            'exported_at' => now()->toIso8601String(),
            'source_tenant_id' => $tenantId,
            'company_name' => $tenant->name,
            'tenant_profile' => [
                'name' => $tenant->name,
                'name_en' => $tenant->name_en ?? null,
                'tax_number' => $tenant->tax_number ?? null,
                'commercial_record' => $tenant->commercial_record ?? null,
                'phone' => $tenant->phone ?? null,
                'address' => $tenant->address ?? null,
                'currency' => $tenant->currency ?? 'JOD',
                'tax_rate' => $tenant->tax_rate ?? 16,
                'print_format' => $tenant->print_format ?? 'A4',
                'invoice_notes' => $tenant->invoice_notes ?? null,
                'industry_profile' => $tenant->industry_profile ?? 'all',
            ],
            'tables' => $tablesData,
            'child_tables' => $childData,
        ];

        $canonical = (string) json_encode($corePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $corePayload['sha256'] = hash('sha256', $canonical);
        $signingKey = self::signingKey();
        if ($signingKey === '') {
            throw new \RuntimeException('Application signing key (APP_KEY) is not configured.');
        }
        $corePayload['hmac_sha256'] = hash_hmac('sha256', $canonical, $signingKey);

        $json = json_encode($corePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $slug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string) ($tenant->name_en ?: ('company_' . $tenantId)));
        $slug = trim((string) $slug, '_') ?: ('company_' . $tenantId);

        return [
            'filename' => "watheeq_{$slug}_backup_" . date('Y-m-d_His') . '.watheeq.json',
            'json' => (string) $json,
            'tables_count' => count($tablesData) + count($childData),
            'rows_count' => $totalRows,
        ];
    }

    /**
     * Atomically restore a `.watheeq.json` backup into `$targetTenantId` (works across laptops & DB engines).
     *
     * @return array{tables_restored:int,rows_restored:int,source_company:string}
     */
    public static function restoreTenant(int $targetTenantId, string $rawJson): array
    {
        $decoded = json_decode($rawJson, true);
        if (!is_array($decoded) || ($decoded['format'] ?? '') !== 'watheeq_tenant_backup_v1') {
            throw new \InvalidArgumentException(t('صيغة ملف النسخة الاحتياطية غير صالحة. يرجى رفع ملف .watheeq.json صادر من منظومة وثيق.'));
        }

        $givenHash = (string) ($decoded['sha256'] ?? '');
        $givenHmac = (string) ($decoded['hmac_sha256'] ?? '');
        $unsigned = $decoded;
        unset($unsigned['sha256'], $unsigned['hmac_sha256']);
        $canonical = (string) json_encode($unsigned, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $expectedHash = hash('sha256', $canonical);
        if ($givenHash === '' || !hash_equals($expectedHash, $givenHash)) {
            throw new \InvalidArgumentException(t('فشل التحقق من سلامة ملف النسخة الاحتياطية (SHA-256 غير مطابق — الملف تالف أو تم تعديله).'));
        }

        $signingKey = self::signingKey();
        if ($signingKey === '' || $givenHmac === '') {
            throw new \InvalidArgumentException(t('فشل التحقق من التوقيع الرقمي لملف النسخة الاحتياطية (HMAC-SHA256 مفقود أو غير صالح).'));
        }
        $expectedHmac = hash_hmac('sha256', $canonical, $signingKey);
        if (!hash_equals($expectedHmac, $givenHmac)) {
            throw new \InvalidArgumentException(t('فشل التحقق من التوقيع الرقمي لملف النسخة الاحتياطية (HMAC-SHA256 غير مطابق — الملف غير موثوق أو تم تعديله).'));
        }

        $tablesData = is_array($decoded['tables'] ?? null) ? $decoded['tables'] : [];
        $childData = is_array($decoded['child_tables'] ?? null) ? $decoded['child_tables'] : [];
        $fkRules = self::fkRemapRules();
        $requiredFks = self::requiredFkColumns();

        $tablesRestored = 0;
        $rowsRestored = 0;

        DB::transaction(function () use ($targetTenantId, $decoded, $tablesData, $childData, $fkRules, $requiredFks, &$tablesRestored, &$rowsRestored) {
            // 1. Update company profile fields (without touching approval_status or subscribed_modules!)
            if (is_array($decoded['tenant_profile'] ?? null)) {
                $p = $decoded['tenant_profile'];
                $allowedProfile = ['name', 'name_en', 'tax_number', 'commercial_record', 'phone', 'address', 'currency', 'tax_rate', 'print_format', 'invoice_notes', 'industry_profile'];
                $profileUpdate = ['updated_at' => now()];
                foreach ($allowedProfile as $col) {
                    if (array_key_exists($col, $p) && Schema::hasColumn('tenants', $col)) {
                        $profileUpdate[$col] = $p[$col];
                    }
                }
                DB::table('tenants')->where('id', $targetTenantId)->update($profileUpdate);
            }

            // 2. Delete ONLY this tenant's existing child & parent rows (reverse order, never touches other tenants!)
            // Transition status away from ('posted','reversed') so trg_jel_no_delete & trg_je_no_delete allow
            // clean restore of ONLY this tenant on both MySQL and SQLite without dropping global triggers.
            if (Schema::hasTable('journal_entries') && Schema::hasColumn('journal_entries', 'tenant_id') && Schema::hasColumn('journal_entries', 'status')) {
                DB::table('journal_entries')
                    ->where('tenant_id', $targetTenantId)
                    ->update(['status' => 'restore_pending']);
            }

            foreach (self::childTables() as $child => [$parent, $fk]) {
                if (Schema::hasTable($child) && Schema::hasTable($parent) && Schema::hasColumn($parent, 'tenant_id')) {
                    $existingParentIds = DB::table($parent)->where('tenant_id', $targetTenantId)->pluck('id')->all();
                    if (!empty($existingParentIds)) {
                        DB::table($child)->whereIn($fk, $existingParentIds)->delete();
                    }
                }
            }
            foreach (array_reverse(self::tenantTables()) as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'tenant_id')) {
                    DB::table($table)->where('tenant_id', $targetTenantId)->delete();
                }
            }

            // 3. Re-insert parent tables in dependency order, recording oldId -> newId map
            $idMap = [];
            $pendingSelfRefs = [];
            $pendingJeSourceRefs = [];
            $originalJeStatuses = [];

            foreach (self::tenantTables() as $table) {
                if (!isset($tablesData[$table]) || !is_array($tablesData[$table]) || !Schema::hasTable($table)) {
                    continue;
                }
                $schemaCols = Schema::getColumnListing($table);
                $colSet = array_flip($schemaCols);
                $idMap[$table] = [];
                $tableReqFks = $requiredFks[$table] ?? [];
                $insertedInTable = 0;

                foreach ($tablesData[$table] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $oldId = $row['id'] ?? null;
                    unset($row['id']);

                    // Enforce target tenant_id
                    if (isset($colSet['tenant_id'])) {
                        $row['tenant_id'] = $targetTenantId;
                    }

                    // Remap known foreign keys strictly: NEVER retain raw unmapped cross-tenant IDs!
                    $skipRow = false;
                    $rowSelfRefs = [];
                    foreach ($fkRules[$table] ?? [] as $fkCol => $refTable) {
                        if (!array_key_exists($fkCol, $row) || $row[$fkCol] === null || $row[$fkCol] === '') {
                            continue;
                        }
                        if ($refTable === $table) {
                            $rowSelfRefs[$fkCol] = $row[$fkCol];
                            $row[$fkCol] = null;
                            continue;
                        }
                        if (isset($idMap[$refTable][$row[$fkCol]])) {
                            $row[$fkCol] = $idMap[$refTable][$row[$fkCol]];
                        } elseif (in_array($fkCol, $tableReqFks, true)) {
                            $skipRow = true;
                            break;
                        } else {
                            $row[$fkCol] = null;
                        }
                    }
                    if ($skipRow) {
                        continue;
                    }

                    // Filter to columns existing in target DB schema
                    $clean = array_intersect_key($row, $colSet);

                    // Defer journal_entries source_id & status so lines and invoices/vouchers remap cleanly
                    $deferredJeSource = null;
                    $origJeStatus = null;
                    if ($table === 'journal_entries') {
                        if (isset($clean['status'])) {
                            $origJeStatus = (string) $clean['status'];
                            $clean['status'] = 'draft';
                        }
                        if (!empty($clean['source_id'])) {
                            $deferredJeSource = [(string) ($clean['source_type'] ?? ''), $clean['source_id']];
                            $clean['source_id'] = null;
                        }
                        if (!empty($clean['source_posting_key'])) {
                            $baseKey = preg_replace('/^t\d+:/', '', (string) $clean['source_posting_key']);
                            $clean['source_posting_key'] = substr("t{$targetTenantId}:" . $baseKey, 0, 120);
                        }
                    }

                    $newId = DB::table($table)->insertGetId($clean);
                    if ($oldId !== null) {
                        $idMap[$table][$oldId] = $newId;
                    }
                    foreach ($rowSelfRefs as $fkCol => $oldRefVal) {
                        $pendingSelfRefs[] = [$table, $newId, $fkCol, $oldRefVal];
                    }
                    if ($deferredJeSource !== null) {
                        $pendingJeSourceRefs[] = [$newId, $deferredJeSource[0], $deferredJeSource[1]];
                    }
                    if ($origJeStatus !== null) {
                        $originalJeStatuses[$newId] = $origJeStatus;
                    }

                    $insertedInTable++;
                    $rowsRestored++;
                }

                if ($insertedInTable > 0) {
                    $tablesRestored++;
                }
            }

            // Apply deferred self-referencing FKs (only if target exists in this backup's $idMap)
            foreach ($pendingSelfRefs as [$table, $newId, $fkCol, $oldRefVal]) {
                if (isset($idMap[$table][$oldRefVal])) {
                    DB::table($table)->where('id', $newId)->update([$fkCol => $idMap[$table][$oldRefVal]]);
                }
            }

            // Apply deferred journal_entries source_id mappings (only if target exists in $idMap)
            foreach ($pendingJeSourceRefs as [$newJeId, $sourceType, $oldSourceId]) {
                $srcTbl = match ($sourceType) {
                    'invoice' => 'invoices',
                    'voucher' => 'vouchers',
                    'payroll' => 'payroll_runs',
                    'stocktake' => 'stocktakes',
                    'project_cost' => 'project_costs',
                    default => null,
                };
                if ($srcTbl && isset($idMap[$srcTbl][$oldSourceId])) {
                    DB::table('journal_entries')->where('id', $newJeId)->update(['source_id' => $idMap[$srcTbl][$oldSourceId]]);
                }
            }

            // 4. Re-insert child tables with strictly verified parent & sibling FKs
            foreach (self::childTables() as $child => [$parent, $fk]) {
                if (!isset($childData[$child]) || !is_array($childData[$child]) || !Schema::hasTable($child)) {
                    continue;
                }
                $schemaCols = Schema::getColumnListing($child);
                $colSet = array_flip($schemaCols);
                $childReqFks = $requiredFks[$child] ?? [$fk];
                $insertedInChild = 0;

                foreach ($childData[$child] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    unset($row['id']);

                    // Primary parent FK MUST exist in $idMap[$parent] — NEVER retain raw cross-tenant parent IDs!
                    if (!array_key_exists($fk, $row) || $row[$fk] === null || !isset($idMap[$parent][$row[$fk]])) {
                        continue;
                    }

                    $skipChild = false;
                    foreach ($fkRules[$child] ?? [] as $fkCol => $refTable) {
                        if (!array_key_exists($fkCol, $row) || $row[$fkCol] === null || $row[$fkCol] === '') {
                            if (in_array($fkCol, $childReqFks, true)) {
                                $skipChild = true;
                                break;
                            }
                            continue;
                        }
                        if (isset($idMap[$refTable][$row[$fkCol]])) {
                            $row[$fkCol] = $idMap[$refTable][$row[$fkCol]];
                        } elseif (in_array($fkCol, $childReqFks, true)) {
                            $skipChild = true;
                            break;
                        } else {
                            $row[$fkCol] = null;
                        }
                    }
                    if ($skipChild) {
                        continue;
                    }

                    $clean = array_intersect_key($row, $colSet);
                    DB::table($child)->insert($clean);
                    $insertedInChild++;
                    $rowsRestored++;
                }

                if ($insertedInChild > 0) {
                    $tablesRestored++;
                }
            }

            // 5. Restore original journal_entries statuses after lines & references are finalized
            foreach ($originalJeStatuses as $newJeId => $origStatus) {
                if ($origStatus !== 'draft') {
                    DB::table('journal_entries')->where('id', $newJeId)->update(['status' => $origStatus]);
                }
            }
        });

        AuditService::log('tenant.backup_restored', 'tenant', $targetTenantId, null, [
            'tables_restored' => $tablesRestored,
            'rows_restored' => $rowsRestored,
            'source_company' => (string) ($decoded['company_name'] ?? ''),
        ], null, $targetTenantId);

        return [
            'tables_restored' => $tablesRestored,
            'rows_restored' => $rowsRestored,
            'source_company' => (string) ($decoded['company_name'] ?? ''),
        ];
    }
}
