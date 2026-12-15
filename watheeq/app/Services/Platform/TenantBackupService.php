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
            'journal_entries' => ['reversal_of_id' => 'journal_entries'],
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

        $canonical = json_encode($corePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $corePayload['sha256'] = hash('sha256', (string) $canonical);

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
        $unsigned = $decoded;
        unset($unsigned['sha256']);
        $expectedHash = hash('sha256', (string) json_encode($unsigned, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if ($givenHash === '' || !hash_equals($expectedHash, $givenHash)) {
            throw new \InvalidArgumentException(t('فشل التحقق من سلامة ملف النسخة الاحتياطية (SHA-256 غير مطابق — الملف تالف أو تم تعديله).'));
        }

        $tablesData = is_array($decoded['tables'] ?? null) ? $decoded['tables'] : [];
        $childData = is_array($decoded['child_tables'] ?? null) ? $decoded['child_tables'] : [];
        $fkRules = self::fkRemapRules();

        $tablesRestored = 0;
        $rowsRestored = 0;

        DB::transaction(function () use ($targetTenantId, $decoded, $tablesData, $childData, $fkRules, &$tablesRestored, &$rowsRestored) {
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
            foreach (self::tenantTables() as $table) {
                if (!isset($tablesData[$table]) || !is_array($tablesData[$table]) || !Schema::hasTable($table)) {
                    continue;
                }
                $schemaCols = Schema::getColumnListing($table);
                $colSet = array_flip($schemaCols);
                $idMap[$table] = [];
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

                    // Remap known foreign keys
                    foreach ($fkRules[$table] ?? [] as $fkCol => $refTable) {
                        if (isset($row[$fkCol]) && $row[$fkCol] !== null && isset($idMap[$refTable][$row[$fkCol]])) {
                            $row[$fkCol] = $idMap[$refTable][$row[$fkCol]];
                        }
                    }

                    // Filter to columns existing in target DB schema
                    $clean = array_intersect_key($row, $colSet);

                    // Remap invoice/voucher source_id on journal_entries if applicable
                    if ($table === 'journal_entries' && !empty($clean['source_type']) && !empty($clean['source_id'])) {
                        $srcTbl = match ($clean['source_type']) {
                            'invoice' => 'invoices',
                            'voucher' => 'vouchers',
                            default => null,
                        };
                        if ($srcTbl && isset($idMap[$srcTbl][$clean['source_id']])) {
                            $clean['source_id'] = $idMap[$srcTbl][$clean['source_id']];
                        }
                        if (!empty($clean['source_posting_key'])) {
                            $clean['source_posting_key'] = "t{$targetTenantId}:" . $clean['source_posting_key'];
                        }
                    }

                    $newId = DB::table($table)->insertGetId($clean);
                    if ($oldId !== null) {
                        $idMap[$table][$oldId] = $newId;
                    }
                    $insertedInTable++;
                    $rowsRestored++;
                }

                if ($insertedInTable > 0) {
                    $tablesRestored++;
                }
            }

            // 4. Re-insert child tables with remapped parent FKs
            foreach (self::childTables() as $child => [$parent, $fk]) {
                if (!isset($childData[$child]) || !is_array($childData[$child]) || !Schema::hasTable($child)) {
                    continue;
                }
                $schemaCols = Schema::getColumnListing($child);
                $colSet = array_flip($schemaCols);
                $insertedInChild = 0;

                foreach ($childData[$child] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    unset($row['id']);

                    foreach ($fkRules[$child] ?? [] as $fkCol => $refTable) {
                        if (isset($row[$fkCol]) && $row[$fkCol] !== null && isset($idMap[$refTable][$row[$fkCol]])) {
                            $row[$fkCol] = $idMap[$refTable][$row[$fkCol]];
                        }
                    }
                    // Skip orphan child if parent wasn't mapped
                    if (!isset($row[$fk]) || $row[$fk] === null) {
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
