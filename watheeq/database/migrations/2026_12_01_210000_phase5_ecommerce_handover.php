<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ecommerce_orders')) {
            Schema::create('ecommerce_orders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('external_order_id', 100);
                $table->string('channel', 50)->default('web');
                $table->decimal('total_amount', 15, 3)->default(0);
                $table->string('status', 30)->default('imported');
                $table->timestamps();
                $table->unique(['tenant_id', 'external_order_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ecommerce_orders');
    }
};
