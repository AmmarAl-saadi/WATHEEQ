<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'is_platform_admin')) {
                    $table->boolean('is_platform_admin')->default(false);
                }
                if (!Schema::hasColumn('users', 'phone')) {
                    $table->string('phone', 40)->nullable();
                }
                if (!Schema::hasColumn('users', 'approval_status')) {
                    $table->string('approval_status', 20)->default('approved');
                }
                if (!Schema::hasColumn('users', 'rejection_reason')) {
                    $table->text('rejection_reason')->nullable();
                }
            });

            // Mark the primary Super Admin (#1 or first admin) as Platform Super Admin
            $firstAdminId = DB::table('users')->where('role', 'admin')->orderBy('id')->value('id');
            if ($firstAdminId) {
                DB::table('users')->where('id', $firstAdminId)->update([
                    'is_platform_admin' => true,
                    'approval_status' => 'approved',
                ]);
            }
        }

        if (Schema::hasTable('tenants')) {
            Schema::table('tenants', function (Blueprint $table) {
                if (!Schema::hasColumn('tenants', 'approval_status')) {
                    $table->string('approval_status', 20)->default('approved');
                }
                if (!Schema::hasColumn('tenants', 'subscribed_modules')) {
                    $table->text('subscribed_modules')->nullable();
                }
                if (!Schema::hasColumn('tenants', 'rejection_reason')) {
                    $table->text('rejection_reason')->nullable();
                }
                if (!Schema::hasColumn('tenants', 'owner_email')) {
                    $table->string('owner_email', 191)->nullable();
                }
                if (!Schema::hasColumn('tenants', 'owner_phone')) {
                    $table->string('owner_phone', 40)->nullable();
                }
            });

            $allMods = json_encode(['accounting', 'inventory', 'pos', 'hr', 'hotels', 'projects']);
            DB::table('tenants')->whereNull('subscribed_modules')->update([
                'subscribed_modules' => $allMods,
                'approval_status' => 'approved',
            ]);
        }
    }

    public function down(): void
    {
        // Non-destructive down
    }
};
