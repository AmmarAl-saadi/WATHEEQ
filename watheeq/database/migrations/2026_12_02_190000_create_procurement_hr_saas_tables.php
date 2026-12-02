<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('purchase_requisitions')) {
            Schema::create('purchase_requisitions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('req_no', 50)->index();
                $table->unsignedBigInteger('requested_by');
                $table->string('status', 30)->default('draft');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('rfqs')) {
            Schema::create('rfqs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('requisition_id')->nullable()->index();
                $table->string('rfq_no', 50)->index();
                $table->string('status', 30)->default('open');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('supplier_quotes')) {
            Schema::create('supplier_quotes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('rfq_id')->index();
                $table->unsignedBigInteger('supplier_id')->index();
                $table->decimal('quoted_total', 15, 3)->default(0);
                $table->boolean('selected')->default(false);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('contracts')) {
            Schema::create('contracts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('employee_id')->index();
                $table->date('start_date');
                $table->date('end_date')->nullable();
                $table->decimal('basic_salary', 15, 3)->default(0);
                $table->string('status', 30)->default('active');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('attachments')) {
            Schema::create('attachments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('attachable_type', 100)->index();
                $table->unsignedBigInteger('attachable_id')->index();
                $table->string('file_name', 255);
                $table->string('mime_type', 100);
                $table->unsignedBigInteger('size_bytes')->default(0);
                $table->string('storage_path', 500);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('plans')) {
            Schema::create('plans', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name', 120);
                $table->decimal('monthly_price', 15, 3)->default(0);
                $table->unsignedInteger('max_users')->default(5);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('subscriptions')) {
            Schema::create('subscriptions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('plan_id')->index();
                $table->date('starts_at');
                $table->date('ends_at')->nullable();
                $table->string('status', 30)->default('active');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('supplier_quotes');
        Schema::dropIfExists('rfqs');
        Schema::dropIfExists('purchase_requisitions');
    }
};
