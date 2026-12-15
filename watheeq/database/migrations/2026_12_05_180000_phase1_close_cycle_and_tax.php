<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // FR-A1: Recurring journal templates
        if (! Schema::hasTable('recurring_templates')) {
            Schema::create('recurring_templates', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('company_id')->nullable()->index();
                $table->string('name');
                $table->string('frequency', 20)->default('monthly'); // daily, weekly, monthly, quarterly, annual
                $table->unsignedInteger('interval')->default(1);
                $table->date('start_date');
                $table->date('end_date')->nullable();
                $table->string('day_rule', 30)->default('day_of_month'); // day_of_month, last_day, last_working_day
                $table->string('currency', 10)->default('JOD');
                $table->boolean('auto_post')->default(false);
                $table->boolean('requires_approval')->default(false);
                $table->timestamp('paused_at')->nullable();
                $table->timestamp('last_run_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('recurring_template_lines')) {
            Schema::create('recurring_template_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('template_id')->index();
                $table->unsignedBigInteger('account_id');
                $table->unsignedBigInteger('cost_centre_id')->nullable();
                $table->string('side', 10); // debit, credit
                $table->string('amount_type', 20)->default('fixed'); // fixed, pct_of_account
                $table->decimal('amount', 18, 3)->default(0);
                $table->decimal('percentage', 8, 4)->nullable();
                $table->unsignedBigInteger('base_account_id')->nullable();
                $table->string('description')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('recurring_runs')) {
            Schema::create('recurring_runs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('template_id');
                $table->string('period_key', 32);
                $table->unsignedBigInteger('journal_entry_id')->nullable();
                $table->string('status', 20)->default('posted'); // posted, draft, queued_closed_period, flagged_zero
                $table->string('note')->nullable();
                $table->timestamps();
                $table->unique(['template_id', 'period_key']);
            });
        }

        // FR-A2: Accruals and prepayment amortisation
        if (Schema::hasTable('journal_entries')) {
            Schema::table('journal_entries', function (Blueprint $table) {
                if (! Schema::hasColumn('journal_entries', 'auto_reverse_on')) {
                    $table->date('auto_reverse_on')->nullable()->index();
                }
                if (! Schema::hasColumn('journal_entries', 'accrual_of_id')) {
                    $table->unsignedBigInteger('accrual_of_id')->nullable()->index();
                }
            });
        }

        if (! Schema::hasTable('amortisation_schedules')) {
            Schema::create('amortisation_schedules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('company_id')->nullable()->index();
                $table->string('name');
                $table->string('source_document_type')->nullable();
                $table->unsignedBigInteger('source_document_id')->nullable();
                $table->unsignedBigInteger('account_id'); // expense or income account
                $table->unsignedBigInteger('offset_account_id'); // prepayment or deferred income account
                $table->decimal('total_amount', 18, 3);
                $table->date('start_date');
                $table->date('end_date');
                $table->unsignedInteger('periods');
                $table->string('method', 30)->default('straight_line'); // straight_line, daily_prorated
                $table->string('status', 20)->default('active'); // active, completed, terminated
                $table->string('currency', 10)->default('JOD');
                $table->string('termination_reason')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('amortisation_rows')) {
            Schema::create('amortisation_rows', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('schedule_id');
                $table->string('period_key', 20); // YYYY-MM
                $table->date('post_date');
                $table->decimal('amount', 18, 3);
                $table->unsignedBigInteger('journal_entry_id')->nullable();
                $table->string('status', 20)->default('pending'); // pending, posted, terminated
                $table->timestamps();
                $table->unique(['schedule_id', 'period_key']);
            });
        }

        // FR-A3: Consolidation and intercompany eliminations
        if (! Schema::hasTable('consolidation_groups')) {
            Schema::create('consolidation_groups', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('name');
                $table->unsignedBigInteger('parent_company_id');
                $table->string('reporting_currency', 10)->default('JOD');
                $table->unsignedBigInteger('translation_reserve_account_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('consolidation_members')) {
            Schema::create('consolidation_members', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('group_id')->index();
                $table->unsignedBigInteger('company_id');
                $table->decimal('ownership_pct', 6, 2)->default(100.00);
                $table->string('method', 20)->default('full'); // full, equity
                $table->date('from_date')->nullable();
                $table->date('to_date')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('consolidation_account_map')) {
            Schema::create('consolidation_account_map', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('group_id')->index();
                $table->unsignedBigInteger('member_account_id');
                $table->string('group_account_code', 50);
                $table->string('group_account_name');
                $table->string('account_type', 30);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('consolidation_runs')) {
            Schema::create('consolidation_runs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('group_id')->index();
                $table->string('period_key', 20);
                $table->string('status', 20)->default('draft'); // draft, approved, superseded
                $table->text('rates_json')->nullable();
                $table->text('unmatched_ic_json')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('consolidation_run_lines')) {
            Schema::create('consolidation_run_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('run_id')->index();
                $table->string('group_account_code', 50);
                $table->string('group_account_name');
                $table->string('account_type', 30);
                $table->decimal('debit', 18, 3)->default(0);
                $table->decimal('credit', 18, 3)->default(0);
                $table->unsignedBigInteger('source_company_id')->nullable();
                $table->boolean('elimination_flag')->default(false);
                $table->string('elimination_reason')->nullable();
                $table->timestamps();
            });
        }

        // FR-A4: Budgets and budget-vs-actual
        if (! Schema::hasTable('budgets')) {
            Schema::create('budgets', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('company_id')->nullable()->index();
                $table->unsignedBigInteger('fiscal_year_id')->nullable();
                $table->string('name');
                $table->unsignedInteger('version')->default(1);
                $table->string('status', 20)->default('draft'); // draft, approved, locked
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('budget_lines')) {
            Schema::create('budget_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('budget_id')->index();
                $table->unsignedBigInteger('account_id');
                $table->unsignedBigInteger('cost_centre_id')->nullable();
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->unsignedBigInteger('project_id')->nullable();
                $table->string('period_key', 20); // YYYY-MM
                $table->decimal('amount', 18, 3)->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('budget_controls')) {
            Schema::create('budget_controls', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('account_group', 50);
                $table->decimal('warn_pct', 5, 2)->default(80.00);
                $table->decimal('block_pct', 5, 2)->default(100.00);
                $table->string('override_permission', 100)->default('accounting.budget.override');
                $table->timestamps();
            });
        }

        // FR-A5: Write-offs with approval
        if (! Schema::hasTable('write_offs')) {
            Schema::create('write_offs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('customer_id')->index();
                $table->string('reason_code', 50);
                $table->text('note')->nullable();
                $table->decimal('total', 18, 3);
                $table->string('status', 20)->default('draft'); // draft, approved, posted, recovered
                $table->unsignedBigInteger('journal_entry_id')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('write_off_lines')) {
            Schema::create('write_off_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('write_off_id')->index();
                $table->unsignedBigInteger('invoice_id')->index();
                $table->decimal('amount', 18, 3);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('write_off_recoveries')) {
            Schema::create('write_off_recoveries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('write_off_id')->index();
                $table->unsignedBigInteger('invoice_id')->index();
                $table->decimal('amount', 18, 3);
                $table->unsignedBigInteger('journal_entry_id')->nullable();
                $table->timestamps();
            });
        }

        // FR-A6: Tax classification and input-tax recoverability
        if (Schema::hasTable('tax_codes')) {
            Schema::table('tax_codes', function (Blueprint $table) {
                if (! Schema::hasColumn('tax_codes', 'classification')) {
                    $table->string('classification', 30)->default('standard'); // standard, zero_rated, exempt, out_of_scope, reverse_charge
                }
                if (! Schema::hasColumn('tax_codes', 'requires_reason')) {
                    $table->boolean('requires_reason')->default(false);
                }
            });
        }

        if (! Schema::hasTable('tax_exemption_reasons')) {
            Schema::create('tax_exemption_reasons', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->nullable()->index();
                $table->string('code', 50)->unique();
                $table->string('name_ar');
                $table->string('name_en');
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('tax_declarations')) {
            Schema::table('tax_declarations', function (Blueprint $table) {
                if (! Schema::hasColumn('tax_declarations', 'classification_totals_json')) {
                    $table->text('classification_totals_json')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        // Forward-only migrations per §12-03
    }
};
