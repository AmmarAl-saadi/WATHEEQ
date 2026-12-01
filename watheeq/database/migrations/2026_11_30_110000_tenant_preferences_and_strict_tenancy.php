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

        // 1. Upgrade system_preferences to support tenant_id
        if (Schema::hasTable('system_preferences')) {
            if (!Schema::hasColumn('system_preferences', 'tenant_id')) {
                Schema::table('system_preferences', function (Blueprint $t) {
                    $t->unsignedBigInteger('tenant_id')->nullable()->after('id')->index();
                });
            }

            // Backfill existing preferences to the default tenant
            DB::table('system_preferences')->whereNull('tenant_id')->update(['tenant_id' => $firstTenant]);

            // If unique on 'key' alone exists, drop it so (tenant_id, key) can be unique per company
            // In SQLite/MySQL, we safely add index or unique
            try {
                Schema::table('system_preferences', function (Blueprint $t) {
                    $t->dropUnique(['key']);
                });
            } catch (\Throwable $e) {
                // SQLite or driver might ignore or key wasn't named this way
            }

            try {
                Schema::table('system_preferences', function (Blueprint $t) {
                    $t->unique(['tenant_id', 'key'], 'uk_system_preferences_tenant_key');
                });
            } catch (\Throwable $e) {
                // Already exists or unsupported
            }
        }

        // 2. Strict Backfill & Clean-up for the six enterprise tables
        $tables = [
            'projects',
            'project_boq_items',
            'purchase_orders',
            'goods_receipt_notes',
            'biometric_attendance_logs',
            'asset_depreciation_runs',
        ];

        foreach ($tables as $tbl) {
            if (Schema::hasTable($tbl)) {
                if (!Schema::hasColumn($tbl, 'tenant_id')) {
                    Schema::table($tbl, function (Blueprint $t) {
                        $t->unsignedBigInteger('tenant_id')->nullable()->index();
                    });
                }
                // Backfill any nulls
                DB::table($tbl)->whereNull('tenant_id')->update(['tenant_id' => $firstTenant]);
            }
        }
    }

    public function down(): void
    {
        // Non-destructive down
    }
};
