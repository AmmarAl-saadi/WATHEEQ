<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // FIX-04/09: cheque custody & transition history (replaces the notes concatenation)
        if (!Schema::hasTable('cheque_movements')) {
            Schema::create('cheque_movements', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('cheque_id')->index();
                $t->string('event', 20); // issued | deposited | cleared | bounced | represented
                $t->string('from_status', 30)->nullable();
                $t->string('to_status', 30);
                $t->decimal('amount', 15, 3);
                $t->date('action_date');
                $t->unsignedBigInteger('journal_entry_id')->nullable();
                $t->string('notes', 500)->nullable();
                $t->timestamps();
            });
        }

        // FIX-05/08: payroll runs + lines
        if (!Schema::hasTable('payroll_runs')) {
            Schema::create('payroll_runs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->string('month', 7);
                $t->string('status', 20)->default('posted');
                $t->unsignedInteger('employees_count')->default(0);
                $t->decimal('gross', 15, 3)->default(0);
                $t->decimal('employee_ssc', 15, 3)->default(0);
                $t->decimal('employer_ssc', 15, 3)->default(0);
                $t->decimal('income_tax', 15, 3)->default(0);
                $t->decimal('other_deductions', 15, 3)->default(0);
                $t->decimal('net', 15, 3)->default(0);
                $t->unsignedBigInteger('journal_entry_id')->nullable();
                $t->timestamps();
                $t->unique(['tenant_id', 'month']);
            });
        }
        if (!Schema::hasTable('payroll_run_lines')) {
            Schema::create('payroll_run_lines', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('payroll_run_id')->index();
                $t->unsignedBigInteger('employee_id')->index();
                $t->string('emp_code', 50)->nullable();
                $t->string('name', 150);
                $t->decimal('basic', 15, 3);
                $t->decimal('allowances', 15, 3)->default(0);
                $t->decimal('ssc_employee', 15, 3)->default(0);
                $t->decimal('ssc_employer', 15, 3)->default(0);
                $t->decimal('income_tax', 15, 3)->default(0);
                $t->decimal('other_deductions', 15, 3)->default(0);
                $t->decimal('net', 15, 3);
                $t->timestamps();
            });
        }

        // FIX-06: persist the per-line tax rate (null = tenant rate was used)
        if (Schema::hasTable('invoice_items') && !Schema::hasColumn('invoice_items', 'tax_rate')) {
            Schema::table('invoice_items', function (Blueprint $t) {
                $t->decimal('tax_rate', 5, 2)->nullable();
            });
        }

        // FIX-12: tenant_id on the six tables that never had it
        $firstTenant = Schema::hasTable('tenants') ? DB::table('tenants')->min('id') : null;
        foreach (['projects', 'project_boq_items', 'purchase_orders', 'goods_receipt_notes', 'biometric_attendance_logs', 'asset_depreciation_runs'] as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'tenant_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->unsignedBigInteger('tenant_id')->nullable()->index();
                });
            }
        }
        if ($firstTenant) {
            // children inherit from their parent where derivable, the rest go to the only existing tenant
            if (Schema::hasTable('project_boq_items') && Schema::hasTable('projects') && Schema::hasColumn('project_boq_items', 'project_id')) {
                foreach (DB::table('projects')->get(['id', 'tenant_id']) as $p) {
                    DB::table('project_boq_items')->where('project_id', $p->id)->whereNull('tenant_id')
                        ->update(['tenant_id' => $p->tenant_id ?: $firstTenant]);
                }
            }
            if (Schema::hasTable('goods_receipt_notes') && Schema::hasTable('purchase_orders') && Schema::hasColumn('goods_receipt_notes', 'purchase_order_id')) {
                foreach (DB::table('purchase_orders')->get(['id', 'tenant_id']) as $po) {
                    DB::table('goods_receipt_notes')->where('purchase_order_id', $po->id)->whereNull('tenant_id')
                        ->update(['tenant_id' => $po->tenant_id ?: $firstTenant]);
                }
            }
            foreach (['projects', 'project_boq_items', 'purchase_orders', 'goods_receipt_notes', 'biometric_attendance_logs', 'asset_depreciation_runs'] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->whereNull('tenant_id')->update(['tenant_id' => $firstTenant]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_run_lines');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('cheque_movements');
    }
};
