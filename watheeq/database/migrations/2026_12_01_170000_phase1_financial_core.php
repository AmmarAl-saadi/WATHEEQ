<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('approval_logs')) {
            Schema::create('approval_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('document_type', 60)->index();
                $table->unsignedBigInteger('document_id')->index();
                $table->string('action', 30); // submitted, approved, rejected, posted, reversed
                $table->unsignedBigInteger('actor_id');
                $table->string('material_hash', 64)->nullable();
                $table->text('reason')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }

        if (!Schema::hasTable('fiscal_periods')) {
            Schema::create('fiscal_periods', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('fiscal_year_id')->index();
                $table->string('name', 60);
                $table->date('start_date');
                $table->date('end_date');
                $table->string('status', 20)->default('open'); // open, closed
                $table->timestamps();
                $table->index(['tenant_id', 'start_date', 'end_date']);
            });
        }

        if (!Schema::hasTable('tax_codes')) {
            Schema::create('tax_codes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('code', 30);
                $table->string('name', 120);
                $table->string('category', 30)->default('standard'); // standard, zero, exempt, out_of_scope
                $table->timestamps();
                $table->unique(['tenant_id', 'code']);
            });
        }

        if (!Schema::hasTable('tax_rules')) {
            Schema::create('tax_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('tax_code_id')->index();
                $table->decimal('rate', 8, 4)->default(0);
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                $table->boolean('is_active')->default(true);
                $table->string('legal_reference', 150)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_rules');
        Schema::dropIfExists('tax_codes');
        Schema::dropIfExists('fiscal_periods');
        Schema::dropIfExists('approval_logs');
    }
};
