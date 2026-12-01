<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('valuation_layers')) {
            Schema::create('valuation_layers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('product_id')->index();
                $table->unsignedBigInteger('warehouse_id')->default(1);
                $table->decimal('qty_in', 15, 3);
                $table->decimal('qty_remaining', 15, 3);
                $table->decimal('unit_cost', 15, 3);
                $table->string('source_type', 50)->nullable();
                $table->unsignedBigInteger('source_id')->nullable();
                $table->timestamps();
                $table->index(['tenant_id', 'product_id', 'qty_remaining']);
            });
        }

        if (!Schema::hasTable('serial_numbers')) {
            Schema::create('serial_numbers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('product_id')->index();
                $table->string('serial_no', 100);
                $table->string('status', 30)->default('available'); // available, reserved, sold
                $table->string('reference_type', 50)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'serial_no']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_numbers');
        Schema::dropIfExists('valuation_layers');
    }
};
