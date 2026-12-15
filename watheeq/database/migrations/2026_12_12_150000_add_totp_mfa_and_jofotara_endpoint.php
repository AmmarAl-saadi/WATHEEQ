<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'mfa_enabled')) {
                    $table->boolean('mfa_enabled')->default(false);
                }
                if (!Schema::hasColumn('users', 'mfa_secret')) {
                    $table->text('mfa_secret')->nullable();
                }
                if (!Schema::hasColumn('users', 'mfa_recovery_codes')) {
                    $table->text('mfa_recovery_codes')->nullable();
                }
                if (!Schema::hasColumn('users', 'mfa_confirmed_at')) {
                    $table->timestamp('mfa_confirmed_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('tenants')) {
            Schema::table('tenants', function (Blueprint $table) {
                if (!Schema::hasColumn('tenants', 'jofotara_endpoint')) {
                    $table->string('jofotara_endpoint', 255)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        // Non-destructive down
    }
};
