<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('landed_costs')) {
            Schema::create('landed_costs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('reference_no', 50)->index();
                $table->string('supplier_name', 150)->nullable();
                $table->decimal('fob_amount', 15, 3)->default(0);
                $table->decimal('freight_cost', 15, 3)->default(0);
                $table->decimal('customs_duty', 15, 3)->default(0);
                $table->decimal('clearance_fees', 15, 3)->default(0);
                $table->decimal('total_landed_cost', 15, 3)->default(0);
                $table->string('status', 30)->default('draft');
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('field_service_orders')) {
            Schema::create('field_service_orders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('order_no', 50)->index();
                $table->string('customer_name', 150);
                $table->string('technician_name', 120)->nullable();
                $table->string('service_type', 100)->default('maintenance');
                $table->date('scheduled_date')->nullable();
                $table->decimal('service_fee', 15, 3)->default(0);
                $table->string('status', 30)->default('scheduled');
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('landed_costs');
        Schema::dropIfExists('field_service_orders');
    }
};
