<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (!Schema::hasColumn('products', 'batch_no')) {
                    $table->string('batch_no', 60)->nullable();
                }
                if (!Schema::hasColumn('products', 'expiry_date')) {
                    $table->date('expiry_date')->nullable();
                }
            });
        }

        if (Schema::hasTable('tenants')) {
            Schema::table('tenants', function (Blueprint $table) {
                if (!Schema::hasColumn('tenants', 'industry_profile')) {
                    $table->string('industry_profile', 40)->default('all');
                }
            });
        }

        if (!Schema::hasTable('pos_tables')) {
            Schema::create('pos_tables', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('zone', 80)->default('Main Hall');
                $table->string('name', 60);
                $table->unsignedSmallInteger('capacity')->default(4);
                $table->string('status', 20)->default('available'); // available, occupied, reserved
                $table->text('current_order_json')->nullable();
                $table->decimal('current_total', 15, 3)->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('stocktakes')) {
            Schema::create('stocktakes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('stocktake_no', 60);
                $table->date('date');
                $table->string('warehouse', 120)->default('المستودع الرئيسي');
                $table->decimal('total_variance_qty', 15, 3)->default(0);
                $table->decimal('total_variance_value', 15, 3)->default(0);
                $table->unsignedBigInteger('journal_entry_id')->nullable();
                $table->text('notes')->nullable();
                $table->string('status', 20)->default('posted');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stocktakes');
        Schema::dropIfExists('pos_tables');
    }
};
