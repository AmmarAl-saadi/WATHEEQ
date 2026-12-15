<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1 completion: the columns and the commitment ledger the wired screens
 * need. Additive only (§12-03); nothing existing is dropped or retyped.
 */
return new class extends Migration
{
    public function up(): void
    {
        // FR-A4: commitments are a first-class balance, not a hard-coded zero.
        if (! Schema::hasTable('budget_commitments')) {
            Schema::create('budget_commitments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('account_id')->index();
                $table->unsignedBigInteger('cost_centre_id')->nullable();
                $table->string('source_type', 40); // purchase_order, requisition, manual
                $table->unsignedBigInteger('source_id');
                $table->string('period_key', 20)->nullable();
                $table->decimal('amount', 18, 3);
                $table->string('status', 20)->default('open'); // open, released, consumed
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('released_at')->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'source_type', 'source_id', 'account_id'], 'budget_commitment_source_unique');
            });
        }

        // FR-A3: a member company must state which ledger (tenant) represents it,
        // so consolidation never compares `tenant_id` against `company_id`.
        if (Schema::hasTable('consolidation_members') && ! Schema::hasColumn('consolidation_members', 'tenant_id')) {
            Schema::table('consolidation_members', function (Blueprint $table) {
                $table->unsignedBigInteger('tenant_id')->nullable()->index();
            });
        }

        // FR-A6: per-line tax classification and recoverability on invoice lines.
        if (Schema::hasTable('invoice_items')) {
            Schema::table('invoice_items', function (Blueprint $table) {
                if (! Schema::hasColumn('invoice_items', 'tax_reason_id')) {
                    $table->unsignedBigInteger('tax_reason_id')->nullable()->index();
                }
                if (! Schema::hasColumn('invoice_items', 'tax_recoverable_pct')) {
                    $table->decimal('tax_recoverable_pct', 6, 3)->nullable();
                }
                if (! Schema::hasColumn('invoice_items', 'tax_classification')) {
                    $table->string('tax_classification', 30)->nullable();
                }
            });
        }

        // Maker-checker needs to know the maker.
        if (Schema::hasTable('write_offs') && ! Schema::hasColumn('write_offs', 'created_by')) {
            Schema::table('write_offs', function (Blueprint $table) {
                $table->unsignedBigInteger('created_by')->nullable()->index();
            });
        }

        if (Schema::hasTable('amortisation_schedules') && ! Schema::hasColumn('amortisation_schedules', 'created_by')) {
            Schema::table('amortisation_schedules', function (Blueprint $table) {
                $table->unsignedBigInteger('created_by')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Forward-only migrations per §12-03.
    }
};
