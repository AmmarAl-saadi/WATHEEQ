<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tax_snapshots')) {
            Schema::create('tax_snapshots', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('document_type', 40)->index();
                $table->unsignedBigInteger('document_id')->index();
                $table->unsignedBigInteger('tax_rule_id')->nullable();
                $table->string('tax_code', 30);
                $table->string('category', 30)->default('standard');
                $table->decimal('rate', 8, 4)->default(0);
                $table->decimal('taxable_base', 15, 3)->default(0);
                $table->decimal('tax_amount', 15, 3)->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_snapshots');
    }
};
