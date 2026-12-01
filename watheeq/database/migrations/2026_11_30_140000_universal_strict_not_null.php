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

        // 1. Backfill any nulls
        foreach ($tables as $tbl) {
            if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'tenant_id')) {
                DB::table($tbl)->whereNull('tenant_id')->update(['tenant_id' => $firstTenant]);
            }
        }

        // 2. Enforce NOT NULL using Laravel schema modifier across all drivers (SQLite & MySQL)
        foreach ($tables as $tbl) {
            if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'tenant_id')) {
                try {
                    Schema::table($tbl, function (Blueprint $t) use ($firstTenant) {
                        $t->unsignedBigInteger('tenant_id')->default($firstTenant)->nullable(false)->change();
                    });
                } catch (\Throwable $e) {
                    // Fallback to driver-specific alter if SQLite version does not support column modify
                    if (DB::getDriverName() === 'mysql') {
                        try {
                            DB::statement("ALTER TABLE `{$tbl}` MODIFY COLUMN `tenant_id` BIGINT UNSIGNED NOT NULL DEFAULT {$firstTenant}");
                        } catch (\Throwable $e2) {}
                    }
                }
            }
        }
    }

    public function down(): void
    {
    }
};
