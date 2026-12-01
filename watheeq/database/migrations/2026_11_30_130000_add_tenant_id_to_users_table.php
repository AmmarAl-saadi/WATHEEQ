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

        // Add tenant_id to users table if not exists
        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'tenant_id')) {
            Schema::table('users', function (Blueprint $t) use ($firstTenant) {
                $t->unsignedBigInteger('tenant_id')->default($firstTenant)->after('id')->index();
            });
        }
    }

    public function down(): void
    {
    }
};
