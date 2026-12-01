<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('quotations')) {
            Schema::create('quotations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('quote_no', 50)->index();
                $table->unsignedBigInteger('customer_id')->index();
                $table->date('quote_date');
                $table->date('valid_until')->nullable();
                $table->decimal('total_amount', 15, 3)->default(0);
                $table->string('status', 30)->default('draft');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('sales_orders')) {
            Schema::create('sales_orders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('order_no', 50)->index();
                $table->unsignedBigInteger('quotation_id')->nullable()->index();
                $table->unsignedBigInteger('customer_id')->index();
                $table->date('order_date');
                $table->decimal('total_amount', 15, 3)->default(0);
                $table->string('status', 30)->default('confirmed');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('bank_transactions')) {
            Schema::create('bank_transactions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('bank_account_id')->default(1)->index();
                $table->date('tx_date');
                $table->string('reference', 100)->nullable();
                $table->string('description', 255)->nullable();
                $table->decimal('amount', 15, 3)->default(0);
                $table->string('type', 20)->default('credit'); // credit, debit
                $table->boolean('matched')->default(false);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_transactions');
        Schema::dropIfExists('sales_orders');
        Schema::dropIfExists('quotations');
    }
};
