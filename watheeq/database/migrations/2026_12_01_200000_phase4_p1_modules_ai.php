<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payroll_rules')) {
            Schema::create('payroll_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('rule_name', 120);
                $table->decimal('employee_ssc_pct', 6, 3)->default(0);
                $table->decimal('employer_ssc_pct', 6, 3)->default(0);
                $table->decimal('ssc_cap', 15, 3)->nullable();
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('project_tasks')) {
            Schema::create('project_tasks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('project_id')->index();
                $table->string('title', 180);
                $table->unsignedBigInteger('assigned_to')->nullable();
                $table->string('status', 30)->default('pending');
                $table->date('due_date')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('project_costs')) {
            Schema::create('project_costs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('project_id')->index();
                $table->string('cost_type', 50); // material, labor, subcontractor, expense
                $table->decimal('amount', 15, 3)->default(0);
                $table->unsignedBigInteger('journal_entry_id')->nullable()->index();
                $table->date('cost_date');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_costs');
        Schema::dropIfExists('project_tasks');
        Schema::dropIfExists('payroll_rules');
    }
};
