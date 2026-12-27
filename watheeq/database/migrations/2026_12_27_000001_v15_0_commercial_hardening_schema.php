<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Watheeq ERP v15.0 — Commercial Hardening Schema Migration
 *
 * Covers:
 * - QA-006, QA-007, QA-008, QA-025: Strict `tenant_id` (NOT NULL, indexed) + composite
 *   per-tenant unique keys across all 9 missing business tables.
 * - QA-066: Replace global `projects.code` unique with composite `(tenant_id, code)`.
 * - QA-020: Add missing `products` fields (`tax_rate`, `is_tax_exempt`, `commission_rate`,
 *   `max_quantity`, `profit_factor`, `brand`).
 * - QA-055: Add `pos_shift_id` and `source` to `invoices` for strict POS shift isolation.
 * - QA-058: Relax `payroll_runs` unique constraint + add reversal audit columns.
 * - QA-104: Create `hotel_folio_charges` relational table.
 * - QA-072, QA-073, QA-051: Ensure `projects.billed_amount`, `fixed_assets.{status,disposed_at}`,
 *   and `stock_transfers.{driver_name,notes}`.
 * - QA-027: Widen all remaining 2-decimal monetary columns & integer quantity columns to
 *   3-decimal JOD precision (`DECIMAL(18,3)` / `DECIMAL(15,3)`).
 *
 * Driver-safe and idempotent across SQLite (testing / local) and MySQL 8 (HostGator live).
 */
return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        $firstTenant = Schema::hasTable('tenants')
            ? ((int) (DB::table('tenants')->min('id') ?: 1))
            : 1;

        // =====================================================================
        // 1. Strict Multi-Tenant Isolation (QA-006, QA-007, QA-008, QA-025, QA-066)
        // =====================================================================

        // 1a. hotel_guests (QA-006)
        $this->ensureTenantColumn('hotel_guests', $firstTenant);
        $this->replaceUniqueWithTenantComposite('hotel_guests', ['guest_no'], 'hotel_guests_tenant_id_guest_no_unique');

        // 1b. print_templates (QA-007)
        $this->ensureTenantColumn('print_templates', $firstTenant);
        $this->replaceUniqueWithTenantComposite('print_templates', ['document_type'], 'print_templates_tenant_id_document_type_unique');

        // 1c. salary_adjustments (QA-008)
        $this->ensureTenantColumn('salary_adjustments', $firstTenant);
        $this->replaceUniqueWithTenantComposite('salary_adjustments', ['voucher_no'], 'salary_adjustments_tenant_id_voucher_no_unique');

        // 1d. price_adjustment_vouchers (QA-008)
        $this->ensureTenantColumn('price_adjustment_vouchers', $firstTenant);
        $this->replaceUniqueWithTenantComposite('price_adjustment_vouchers', ['voucher_no'], 'price_adjustment_vouchers_tenant_id_voucher_no_unique');

        // 1e. stock_transfers & stock_transfer_items (QA-008, QA-051)
        $this->ensureTenantColumn('stock_transfers', $firstTenant);
        $this->replaceUniqueWithTenantComposite('stock_transfers', ['transfer_no'], 'stock_transfers_tenant_id_transfer_no_unique');
        if (Schema::hasTable('stock_transfers')) {
            Schema::table('stock_transfers', function (Blueprint $table) {
                if (!Schema::hasColumn('stock_transfers', 'driver_name')) {
                    $table->string('driver_name', 120)->nullable();
                }
                if (!Schema::hasColumn('stock_transfers', 'notes')) {
                    $table->text('notes')->nullable();
                }
            });
        }
        $this->ensureTenantColumn('stock_transfer_items', $firstTenant, [
            'parent_table' => 'stock_transfers',
            'fk' => 'stock_transfer_id',
        ]);

        // 1f. manufacturing_vouchers & manufacturing_items (QA-008)
        $this->ensureTenantColumn('manufacturing_vouchers', $firstTenant);
        $this->replaceUniqueWithTenantComposite('manufacturing_vouchers', ['voucher_no'], 'manufacturing_vouchers_tenant_id_voucher_no_unique');
        $this->ensureTenantColumn('manufacturing_items', $firstTenant, [
            'parent_table' => 'manufacturing_vouchers',
            'fk' => 'manufacturing_voucher_id',
        ]);

        // 1g. installment_vouchers (QA-025)
        $this->ensureTenantColumn('installment_vouchers', $firstTenant, [
            'parent_table' => 'invoices',
            'fk' => 'invoice_id',
        ]);
        if (
            Schema::hasTable('installment_vouchers')
            && Schema::hasTable('contacts')
            && Schema::hasColumn('installment_vouchers', 'customer_id')
            && Schema::hasColumn('contacts', 'tenant_id')
        ) {
            $contactTenants = DB::table('contacts')->pluck('tenant_id', 'id');
            $rows = DB::table('installment_vouchers')
                ->whereNull('invoice_id')
                ->whereNotNull('customer_id')
                ->get(['id', 'customer_id']);
            foreach ($rows as $row) {
                $tId = $contactTenants[$row->customer_id] ?? null;
                if ($tId) {
                    DB::table('installment_vouchers')->where('id', $row->id)->update(['tenant_id' => (int) $tId]);
                }
            }
        }
        $this->replaceUniqueWithTenantComposite('installment_vouchers', ['voucher_no'], 'installment_vouchers_tenant_id_voucher_no_unique');

        // 1h. projects global unique('code') -> composite (tenant_id, code) (QA-066, QA-072)
        if (Schema::hasTable('projects')) {
            $this->ensureTenantColumn('projects', $firstTenant);
            $this->replaceUniqueWithTenantComposite('projects', ['code'], 'projects_tenant_id_code_unique');
            if (!Schema::hasColumn('projects', 'billed_amount')) {
                Schema::table('projects', function (Blueprint $table) {
                    $table->decimal('billed_amount', 18, 3)->default(0.000);
                });
            }
        }

        // =====================================================================
        // 2. Missing Products Fields (QA-020 / BUG-03)
        // =====================================================================
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (!Schema::hasColumn('products', 'tax_rate')) {
                    $table->decimal('tax_rate', 5, 2)->default(16.00);
                }
                if (!Schema::hasColumn('products', 'is_tax_exempt')) {
                    $table->boolean('is_tax_exempt')->default(false);
                }
                if (!Schema::hasColumn('products', 'commission_rate')) {
                    $table->decimal('commission_rate', 5, 2)->default(0.00);
                }
                if (!Schema::hasColumn('products', 'max_quantity')) {
                    $table->decimal('max_quantity', 15, 3)->nullable();
                }
                if (!Schema::hasColumn('products', 'profit_factor')) {
                    $table->decimal('profit_factor', 8, 3)->default(0.000);
                }
                if (!Schema::hasColumn('products', 'brand')) {
                    $table->string('brand', 120)->nullable()->index();
                }
            });
        }

        // =====================================================================
        // 3. POS Shift Isolation Columns on Invoices (QA-055)
        // =====================================================================
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (!Schema::hasColumn('invoices', 'pos_shift_id')) {
                    $table->unsignedBigInteger('pos_shift_id')->nullable()->index();
                }
                if (!Schema::hasColumn('invoices', 'source')) {
                    $table->string('source', 32)->nullable()->index();
                }
            });

            // Backfill existing POS invoices tagged inside custom_data JSON
            if (Schema::hasColumn('invoices', 'custom_data')) {
                DB::table('invoices')
                    ->whereNull('source')
                    ->where('custom_data', 'like', '%"source":"pos"%')
                    ->update(['source' => 'pos']);
            }
        }

        // =====================================================================
        // 4. Payroll Reversal Unlock (QA-058)
        // =====================================================================
        if (Schema::hasTable('payroll_runs')) {
            $this->dropUniqueIndexOnColumns('payroll_runs', ['tenant_id', 'month']);
            if (!$this->hasIndexOnColumns('payroll_runs', ['tenant_id', 'month'], false)) {
                Schema::table('payroll_runs', function (Blueprint $table) {
                    $table->index(['tenant_id', 'month'], 'payroll_runs_tenant_id_month_index');
                });
            }

            Schema::table('payroll_runs', function (Blueprint $table) {
                if (!Schema::hasColumn('payroll_runs', 'reversed_at')) {
                    $table->timestamp('reversed_at')->nullable();
                }
                if (!Schema::hasColumn('payroll_runs', 'reversal_journal_entry_id')) {
                    $table->unsignedBigInteger('reversal_journal_entry_id')->nullable();
                }
                if (!Schema::hasColumn('payroll_runs', 'reversal_reason')) {
                    $table->string('reversal_reason', 500)->nullable();
                }
            });
        }

        // =====================================================================
        // 5. Hotel Folio Charges Table (QA-104)
        // =====================================================================
        if (!Schema::hasTable('hotel_folio_charges')) {
            Schema::create('hotel_folio_charges', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('booking_id')->index();
                $table->string('description');
                $table->decimal('amount', 18, 3);
                $table->date('charge_date')->nullable();
                $table->unsignedBigInteger('journal_entry_id')->nullable();
                $table->unsignedBigInteger('reversal_journal_entry_id')->nullable();
                $table->timestamp('reversed_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['tenant_id', 'booking_id'], 'hotel_folio_charges_tenant_booking_index');
            });
        }

        // =====================================================================
        // 6. Fixed Assets Disposal Tracking (QA-073)
        // =====================================================================
        if (Schema::hasTable('fixed_assets')) {
            Schema::table('fixed_assets', function (Blueprint $table) {
                if (!Schema::hasColumn('fixed_assets', 'status')) {
                    $table->string('status', 32)->default('active')->index();
                }
                if (!Schema::hasColumn('fixed_assets', 'disposed_at')) {
                    $table->timestamp('disposed_at')->nullable();
                }
            });
        }

        // =====================================================================
        // 7. 3-Decimal JOD & Fractional Quantity Precision Widening (QA-027)
        // =====================================================================
        $wideningMap = [
            'contacts' => [
                ['credit_limit', 18, 3, false, 5000.000],
            ],
            'products' => [
                ['min_price', 18, 3, false, 0.000],
                ['max_price', 18, 3, false, 0.000],
                ['wholesale_price', 18, 3, false, 0.000],
                ['min_quantity', 15, 3, false, 5.000],
                ['quantity', 15, 3, false, 0.000],
            ],
            'invoice_items' => [
                ['quantity', 15, 3, false, 1.000],
            ],
            'fixed_assets' => [
                ['purchase_cost', 18, 3, false, 0.000],
                ['salvage_value', 18, 3, false, 0.000],
                ['accumulated_depreciation', 18, 3, false, 0.000],
                ['book_value', 18, 3, false, 0.000],
            ],
            'bank_reconciliations' => [
                ['bank_statement_balance', 18, 3, false, 0.000],
                ['book_balance', 18, 3, false, 0.000],
                ['difference', 18, 3, false, 0.000],
            ],
            'tax_declarations' => [
                ['taxable_sales', 18, 3, false, 0.000],
                ['output_tax', 18, 3, false, 0.000],
                ['taxable_purchases', 18, 3, false, 0.000],
                ['input_tax', 18, 3, false, 0.000],
                ['net_tax_payable', 18, 3, false, 0.000],
            ],
            'employees' => [
                ['basic_salary', 18, 3, false, 0.000],
                ['allowances', 18, 3, false, 0.000],
                ['deductions', 18, 3, false, 0.000],
                ['net_salary', 18, 3, false, 0.000],
                ['daily_salary', 18, 3, false, 0.000],
                ['hourly_rate', 18, 3, false, 0.000],
                ['overtime_hourly_rate', 18, 3, false, 0.000],
            ],
            'employee_vouchers' => [
                ['amount', 18, 3, false, 0.000],
                ['amount_base_currency', 18, 3, false, 0.000],
            ],
            'hr_settings' => [
                ['annual_resident_exemption', 18, 3, false, 9000.000],
            ],
            'hotel_rooms' => [
                ['nightly_rate', 18, 3, false, 0.000],
            ],
            'hotel_bookings' => [
                ['total_amount', 18, 3, false, 0.000],
                ['paid_amount', 18, 3, false, 0.000],
            ],
            'dispatches' => [
                ['total_qty', 15, 3, false, 1.000],
            ],
            'pos_tables' => [
                ['current_order_total', 18, 3, false, 0.000],
            ],
            'pos_shifts' => [
                ['opening_cash', 18, 3, false, 100.000],
                ['cash_sales', 18, 3, false, 0.000],
                ['card_sales', 18, 3, false, 0.000],
                ['expected_cash', 18, 3, false, 100.000],
                ['actual_cash', 18, 3, true, null],
                ['difference', 18, 3, false, 0.000],
            ],
            'voucher_cheques' => [
                ['amount', 18, 3, false, 0.000],
                ['amount_base', 18, 3, false, 0.000],
            ],
            'stock_transfer_items' => [
                ['quantity', 15, 3, false, 1.000],
            ],
            'manufacturing_vouchers' => [
                ['output_quantity', 15, 3, false, 1.000],
                ['unit_cost', 18, 3, false, 0.000],
                ['total_cost', 18, 3, false, 0.000],
            ],
            'manufacturing_items' => [
                ['quantity', 15, 3, false, 1.000],
                ['unit_cost', 18, 3, false, 0.000],
                ['total_cost', 18, 3, false, 0.000],
            ],
            'projects' => [
                ['billed_amount', 18, 3, false, 0.000],
            ],
        ];

        $this->widenColumns($wideningMap, $driver);
    }

    public function down(): void
    {
        // Forward-only commercial hardening migration: dropping tenant_id or shrinking
        // monetary precision would cause data loss / cross-tenant exposure.
    }

    // =========================================================================
    // Driver-Safe Schema Helpers
    // =========================================================================

    /**
     * @param array{parent_table:string,fk:string}|null $parentBackfill
     */
    private function ensureTenantColumn(string $table, int $firstTenant, ?array $parentBackfill = null): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }

        if (!Schema::hasColumn($table, 'tenant_id')) {
            Schema::table($table, function (Blueprint $t) use ($firstTenant) {
                $t->unsignedBigInteger('tenant_id')->default($firstTenant)->after('id')->index();
            });
        }

        if ($parentBackfill !== null) {
            $parentTable = $parentBackfill['parent_table'];
            $fk = $parentBackfill['fk'];
            if (
                Schema::hasTable($parentTable)
                && Schema::hasColumn($parentTable, 'tenant_id')
                && Schema::hasColumn($table, $fk)
            ) {
                $parentTenants = DB::table($parentTable)->pluck('tenant_id', 'id');
                foreach ($parentTenants as $parentId => $pTenant) {
                    if ($pTenant) {
                        DB::table($table)
                            ->where($fk, $parentId)
                            ->update(['tenant_id' => (int) $pTenant]);
                    }
                }
            }
        }

        DB::table($table)->whereNull('tenant_id')->update(['tenant_id' => $firstTenant]);

        $driver = DB::getDriverName();
        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement("ALTER TABLE `{$table}` MODIFY COLUMN `tenant_id` BIGINT UNSIGNED NOT NULL DEFAULT {$firstTenant}");
        }

        if (!$this->hasIndexOnColumns($table, ['tenant_id'], false)) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->index('tenant_id', "{$table}_tenant_id_index");
            });
        }
    }

    /**
     * Drop any single-column global unique index on `$columns` and add composite `(tenant_id, ...$columns)`.
     *
     * @param array<int,string> $columns
     */
    private function replaceUniqueWithTenantComposite(string $table, array $columns, string $compositeName): void
    {
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'tenant_id')) {
            return;
        }

        foreach ($columns as $col) {
            if (!Schema::hasColumn($table, $col)) {
                return;
            }
        }

        $this->dropUniqueIndexOnColumns($table, $columns);

        $compositeCols = array_merge(['tenant_id'], $columns);
        if (!$this->hasIndexOnColumns($table, $compositeCols, true)) {
            Schema::table($table, function (Blueprint $t) use ($compositeCols, $compositeName) {
                $t->unique($compositeCols, $compositeName);
            });
        }
    }

    /**
     * @param array<int,string> $columns
     */
    private function dropUniqueIndexOnColumns(string $table, array $columns): void
    {
        $targetCols = array_map('strtolower', $columns);
        $indexes = $this->listTableIndexes($table);

        foreach ($indexes as $idx) {
            if (empty($idx['unique']) || !empty($idx['primary'])) {
                continue;
            }
            $idxCols = array_map('strtolower', $idx['columns'] ?? []);
            if ($idxCols !== $targetCols) {
                continue;
            }

            $name = (string) ($idx['name'] ?? '');
            if ($name === '') {
                continue;
            }

            $driver = DB::getDriverName();
            if ($driver === 'sqlite') {
                // SQLite auto-indexes created by inline UNIQUE constraints start with sqlite_autoindex_
                if (str_starts_with(strtolower($name), 'sqlite_autoindex_')) {
                    Schema::disableForeignKeyConstraints();
                    try {
                        Schema::table($table, function (Blueprint $t) use ($columns) {
                            $t->dropUnique($columns);
                        });
                    } finally {
                        Schema::enableForeignKeyConstraints();
                    }
                } else {
                    DB::statement('DROP INDEX IF EXISTS "' . str_replace('"', '""', $name) . '"');
                }
            } elseif ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement('ALTER TABLE `' . $table . '` DROP INDEX `' . $name . '`');
            } else {
                Schema::table($table, function (Blueprint $t) use ($name) {
                    $t->dropUnique($name);
                });
            }
        }
    }

    /**
     * @param array<int,string> $columns
     */
    private function hasIndexOnColumns(string $table, array $columns, bool $requireUnique): bool
    {
        $targetCols = array_map('strtolower', $columns);
        foreach ($this->listTableIndexes($table) as $idx) {
            if ($requireUnique && empty($idx['unique'])) {
                continue;
            }
            $idxCols = array_map('strtolower', $idx['columns'] ?? []);
            if ($idxCols === $targetCols) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int,array{name:string,columns:array<int,string>,unique:bool,primary:bool}>
     */
    private function listTableIndexes(string $table): array
    {
        try {
            return Schema::getIndexes($table);
        } catch (\Throwable $e) {
            // Driver fallback if Schema::getIndexes() is unavailable
        }

        $driver = DB::getDriverName();
        $result = [];

        if ($driver === 'sqlite') {
            $rows = DB::select('PRAGMA index_list("' . $table . '")');
            foreach ($rows as $row) {
                $name = (string) $row->name;
                $info = DB::select('PRAGMA index_info("' . str_replace('"', '""', $name) . '")');
                $cols = array_map(static fn ($c) => (string) $c->name, $info);
                $result[] = [
                    'name' => $name,
                    'columns' => $cols,
                    'unique' => (bool) $row->unique,
                    'primary' => ($row->origin ?? '') === 'pk',
                ];
            }
        } elseif ($driver === 'mysql' || $driver === 'mariadb') {
            $rows = DB::select(
                'SELECT INDEX_NAME, NON_UNIQUE, COLUMN_NAME, SEQ_IN_INDEX FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY INDEX_NAME, SEQ_IN_INDEX',
                [$table]
            );
            $grouped = [];
            foreach ($rows as $row) {
                $name = (string) $row->INDEX_NAME;
                if (!isset($grouped[$name])) {
                    $grouped[$name] = [
                        'name' => $name,
                        'columns' => [],
                        'unique' => ((int) $row->NON_UNIQUE) === 0,
                        'primary' => strtoupper($name) === 'PRIMARY',
                    ];
                }
                $grouped[$name]['columns'][] = (string) $row->COLUMN_NAME;
            }
            $result = array_values($grouped);
        }

        return $result;
    }

    /**
     * @param array<string,array<int,array{0:string,1:int,2:int,3:bool,4:float|null}>> $wideningMap
     */
    private function widenColumns(array $wideningMap, string $driver): void
    {
        if ($driver === 'mysql' || $driver === 'mariadb') {
            foreach ($wideningMap as $table => $specs) {
                if (!Schema::hasTable($table)) {
                    continue;
                }
                foreach ($specs as [$col, $precision, $scale, $nullable, $default]) {
                    if (!Schema::hasColumn($table, $col)) {
                        continue;
                    }

                    // Never shrink a column that is already decimal with >= target precision & scale
                    $meta = DB::selectOne(
                        'SELECT DATA_TYPE, NUMERIC_PRECISION, NUMERIC_SCALE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1',
                        [$table, $col]
                    );
                    if (
                        $meta
                        && strtolower((string) $meta->DATA_TYPE) === 'decimal'
                        && (int) $meta->NUMERIC_PRECISION >= $precision
                        && (int) $meta->NUMERIC_SCALE >= $scale
                    ) {
                        continue;
                    }

                    if (!$nullable && $default !== null) {
                        DB::table($table)->whereNull($col)->update([$col => $default]);
                    }

                    $nullSql = $nullable
                        ? 'NULL DEFAULT NULL'
                        : 'NOT NULL DEFAULT ' . number_format((float) $default, $scale, '.', '');
                    DB::statement("ALTER TABLE `{$table}` MODIFY COLUMN `{$col}` DECIMAL({$precision},{$scale}) {$nullSql}");
                }
            }

            return;
        }

        // SQLite uses dynamic type affinity (NUMERIC/REAL) and already stores full
        // 3-decimal JOD values and fractional quantities (e.g. 1.375) without
        // truncation. Skipping table rebuilds on SQLite matches
        // `2026_11_29_100000_accounting_engine_core` and preserves `sqlite_sequence`
        // counters across all existing tables.
        if ($driver === 'sqlite') {
            return;
        }

        // PostgreSQL / SQL Server / other non-SQLite drivers: widen via Laravel Blueprint change().
        foreach ($wideningMap as $table => $specs) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $validSpecs = [];
            foreach ($specs as $spec) {
                [$col, $precision, $scale, $nullable, $default] = $spec;
                if (!Schema::hasColumn($table, $col)) {
                    continue;
                }
                if (!$nullable && $default !== null) {
                    DB::table($table)->whereNull($col)->update([$col => $default]);
                }
                $validSpecs[] = $spec;
            }

            if ($validSpecs === []) {
                continue;
            }

            Schema::table($table, function (Blueprint $t) use ($validSpecs) {
                foreach ($validSpecs as [$col, $precision, $scale, $nullable, $default]) {
                    $column = $t->decimal($col, $precision, $scale);
                    if ($nullable) {
                        $column->nullable();
                    } else {
                        $column->nullable(false)->default($default);
                    }
                    $column->change();
                }
            });
        }
    }
};
