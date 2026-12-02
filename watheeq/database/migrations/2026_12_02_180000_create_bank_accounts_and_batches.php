<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bank_accounts')) {
            Schema::create('bank_accounts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('account_id')->nullable()->index();
                $table->string('bank_name', 120);
                $table->string('iban', 50)->nullable();
                $table->string('currency', 10)->default('JOD');
                $table->decimal('opening_balance', 15, 3)->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('batches')) {
            Schema::create('batches', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('product_id')->index();
                $table->string('batch_no', 80);
                $table->date('expiry_date')->nullable()->index();
                $table->decimal('qty_remaining', 15, 3)->default(0);
                $table->timestamps();
                $table->unique(['tenant_id', 'product_id', 'batch_no']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('batches');
        Schema::dropIfExists('bank_accounts');
    }
};
