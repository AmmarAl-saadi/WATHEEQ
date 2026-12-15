<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phases 2 (FR-D1/D2), 4 (FR-E1/E3/E4/E5) and 5 (evidence) — new tables only.
 * Additive per §12-03; the down() is intentionally empty (forward-only).
 */
return new class extends Migration
{
    public function up(): void
    {
        // FR-D1 — one collection case per overdue customer.
        if (! Schema::hasTable('collection_cases')) {
            Schema::create('collection_cases', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('customer_id')->index();
                $table->unsignedBigInteger('owner_id')->nullable()->index();
                $table->string('status', 20)->default('open'); // open, promised, broken, resolved
                $table->decimal('total_overdue', 18, 3)->default(0);
                $table->date('oldest_due_date')->nullable();
                $table->date('promise_date')->nullable();
                $table->decimal('promise_amount', 18, 3)->nullable();
                $table->timestamp('assigned_at')->nullable();
                $table->timestamp('last_action_at')->nullable();
                $table->timestamp('last_calculated_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'customer_id'], 'collection_case_customer_unique');
            });
        }

        if (! Schema::hasTable('collection_actions')) {
            Schema::create('collection_actions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('case_id')->index();
                $table->string('kind', 20); // call, email, visit, note, promise_broken
                $table->string('outcome', 40)->nullable();
                $table->text('note')->nullable();
                $table->date('promise_date')->nullable();
                $table->decimal('promise_amount', 18, 3)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        // FR-D2 — dunning levels and the issues they produce.
        if (! Schema::hasTable('dunning_levels')) {
            Schema::create('dunning_levels', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedInteger('level');
                $table->unsignedInteger('days_overdue');
                $table->string('template_ar', 500);
                $table->string('template_en', 500);
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->unique(['tenant_id', 'level'], 'dunning_level_unique');
            });
        }

        if (! Schema::hasTable('dunning_issues')) {
            Schema::create('dunning_issues', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('customer_id')->index();
                $table->unsignedBigInteger('level_id')->index();
                $table->string('period_key', 20); // YYYY-MM
                $table->decimal('amount', 18, 3)->default(0);
                $table->string('status', 20)->default('issued');
                $table->unsignedBigInteger('delivery_id')->nullable();
                $table->timestamp('issued_at')->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'customer_id', 'level_id', 'period_key'], 'dunning_issue_period_unique');
            });
        }

        // FR-E1 — hashed bearer tokens for the write API.
        if (! Schema::hasTable('api_tokens')) {
            Schema::create('api_tokens', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('name');
                $table->string('token_hash', 64)->unique();
                $table->string('abilities_json', 500)->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        // FR-E5 — the performance evidence the P4 exit criterion asks for.
        if (! Schema::hasTable('performance_samples')) {
            Schema::create('performance_samples', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('probe', 60);
                $table->decimal('ms', 10, 3);
                $table->unsignedInteger('query_count')->default(0);
                $table->boolean('within_budget')->default(true);
                $table->timestamp('recorded_at')->nullable();
            });
        }

        // FR-E4 — the restore drill record the P0 exit criterion asks for.
        if (! Schema::hasTable('system_drills')) {
            Schema::create('system_drills', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 40); // backup_restore
                $table->decimal('rto_seconds', 10, 3)->default(0);
                $table->unsignedInteger('tables_checked')->default(0);
                $table->unsignedInteger('rows_checked')->default(0);
                $table->string('checksum', 64)->nullable();
                $table->string('evidence_path')->nullable();
                $table->timestamp('performed_at')->nullable();
                $table->timestamps();
            });
        }

        // FR-E3 — the audit chain needs the two columns it hashes over.
        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                if (! Schema::hasColumn('audit_logs', 'prev_hash')) {
                    $table->string('prev_hash', 64)->nullable();
                }
                if (! Schema::hasColumn('audit_logs', 'row_hash')) {
                    $table->string('row_hash', 64)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        // Forward-only migrations per §12-03.
    }
};
