<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $firstTenant = Schema::hasTable('tenants') ? (DB::table('tenants')->min('id') ?: 1) : 1;

        // 1. Add tenant_id to users table if not exists
        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'tenant_id')) {
            Schema::table('users', function (Blueprint $t) use ($firstTenant) {
                $t->unsignedBigInteger('tenant_id')->default($firstTenant)->after('id')->index();
            });
        }

        // 2. Backfill null tenant_id across all relevant tables
        $tables = [
            'users',
            'system_preferences',
            'projects',
            'project_boq_items',
            'purchase_orders',
            'goods_receipt_notes',
            'biometric_attendance_logs',
            'asset_depreciation_runs',
        ];

        foreach ($tables as $tbl) {
            if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'tenant_id')) {
                DB::table($tbl)->whereNull('tenant_id')->update(['tenant_id' => $firstTenant]);
            }
        }

        // 3. MySQL / MariaDB engine-level NOT NULL modification
        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            $alterStatements = [
                "ALTER TABLE `users` MODIFY COLUMN `tenant_id` BIGINT UNSIGNED NOT NULL DEFAULT 1",
                "ALTER TABLE `system_preferences` MODIFY COLUMN `tenant_id` BIGINT UNSIGNED NOT NULL DEFAULT 1",
                "ALTER TABLE `projects` MODIFY COLUMN `tenant_id` BIGINT UNSIGNED NOT NULL DEFAULT 1",
                "ALTER TABLE `project_boq_items` MODIFY COLUMN `tenant_id` BIGINT UNSIGNED NOT NULL DEFAULT 1",
                "ALTER TABLE `purchase_orders` MODIFY COLUMN `tenant_id` BIGINT UNSIGNED NOT NULL DEFAULT 1",
                "ALTER TABLE `goods_receipt_notes` MODIFY COLUMN `tenant_id` BIGINT UNSIGNED NOT NULL DEFAULT 1",
                "ALTER TABLE `biometric_attendance_logs` MODIFY COLUMN `tenant_id` BIGINT UNSIGNED NOT NULL DEFAULT 1",
                "ALTER TABLE `asset_depreciation_runs` MODIFY COLUMN `tenant_id` BIGINT UNSIGNED NOT NULL DEFAULT 1",
            ];

            foreach ($alterStatements as $sql) {
                try {
                    DB::statement($sql);
                } catch (\Throwable $e) {
                    // Ignore if already applied
                }
            }
        }
    }

    public function down(): void
    {
    }
};
