<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('crm_leads')) {
            Schema::create('crm_leads', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('name');
                $table->string('company')->nullable();
                $table->string('phone')->nullable();
                $table->string('email')->nullable();
                $table->enum('stage', ['new', 'contacted', 'qualified', 'proposal', 'won', 'lost'])->default('new');
                $table->decimal('expected_value', 15, 3)->default(0.000);
                $table->date('follow_up_date')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('jofotara_outbox')) {
            Schema::create('jofotara_outbox', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('invoice_id')->index();
                $table->string('status', 30)->default('pending'); // pending, retrying, succeeded, failed
                $table->unsignedInteger('attempts')->default(0);
                $table->text('last_error')->nullable();
                $table->timestamp('next_retry_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('manufacturing_boms')) {
            Schema::create('manufacturing_boms', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('bom_code')->index();
                $table->string('product_name');
                $table->unsignedBigInteger('finished_product_id')->nullable();
                $table->decimal('quantity_produced', 15, 3)->default(1.000);
                $table->decimal('material_cost', 15, 3)->default(0.000);
                $table->decimal('labor_cost', 15, 3)->default(0.000);
                $table->string('status', 30)->default('draft'); // draft, completed
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'mfa_enabled')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('mfa_enabled')->default(false)->after('is_active');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_boms');
        Schema::dropIfExists('jofotara_outbox');
        Schema::dropIfExists('crm_leads');
    }
};
