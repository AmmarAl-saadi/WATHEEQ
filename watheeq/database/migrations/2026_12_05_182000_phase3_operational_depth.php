<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // FR-C1: Biometric attendance import & shifts
        if (! Schema::hasTable('attendance_shifts')) {
            Schema::create('attendance_shifts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('name');
                $table->time('start_time');
                $table->time('end_time');
                $table->unsignedInteger('grace_minutes')->default(15);
                $table->boolean('crosses_midnight')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('attendance_imports')) {
            Schema::create('attendance_imports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('device_name');
                $table->string('file_name')->nullable();
                $table->unsignedInteger('rows_read')->default(0);
                $table->unsignedInteger('rows_imported')->default(0);
                $table->unsignedInteger('rows_skipped')->default(0);
                $table->text('errors_json')->nullable();
                $table->timestamps();
            });
        }

        // FR-C2: Fixed-asset disposal, impairment, revaluation, transfer
        if (! Schema::hasTable('asset_disposals')) {
            Schema::create('asset_disposals', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('asset_id')->index();
                $table->string('kind', 20); // sale, scrap, trade_in
                $table->date('disposal_date');
                $table->decimal('proceeds', 18, 3)->default(0);
                $table->decimal('net_book_value', 18, 3)->default(0);
                $table->decimal('gain_loss', 18, 3)->default(0);
                $table->unsignedBigInteger('journal_entry_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('asset_impairments')) {
            Schema::create('asset_impairments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('asset_id')->index();
                $table->date('impairment_date');
                $table->decimal('amount', 18, 3);
                $table->string('basis');
                $table->unsignedBigInteger('journal_entry_id')->nullable();
                $table->timestamps();
            });
        }

        // FR-C3: Manufacturing work orders & absorption
        if (! Schema::hasTable('work_orders')) {
            Schema::create('work_orders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('bom_id')->nullable();
                $table->unsignedBigInteger('product_id');
                $table->decimal('qty_planned', 18, 3);
                $table->decimal('qty_completed', 18, 3)->default(0);
                $table->decimal('material_cost', 18, 3)->default(0);
                $table->decimal('labour_cost', 18, 3)->default(0);
                $table->decimal('overhead_cost', 18, 3)->default(0);
                $table->string('status', 20)->default('planned'); // planned, in_progress, completed
                $table->timestamps();
            });
        }

        // FR-C4: Project progress billing, retention, bid guarantees
        if (! Schema::hasTable('progress_billings')) {
            Schema::create('progress_billings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('project_id')->index();
                $table->string('period_key', 20);
                $table->decimal('gross_amount', 18, 3);
                $table->decimal('retention_amount', 18, 3)->default(0);
                $table->decimal('net_amount', 18, 3);
                $table->string('status', 20)->default('draft');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('bid_guarantees')) {
            Schema::create('bid_guarantees', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('project_id')->index();
                $table->string('bank_name');
                $table->decimal('amount', 18, 3);
                $table->date('expiry_date');
                $table->timestamp('returned_at')->nullable();
                $table->timestamps();
            });
        }

        // FR-C5: Counting modes & replenishment
        if (! Schema::hasTable('product_replenishment')) {
            Schema::create('product_replenishment', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('product_id')->index();
                $table->unsignedBigInteger('warehouse_id')->index();
                $table->decimal('reorder_point', 18, 3)->default(0);
                $table->decimal('safety_stock', 18, 3)->default(0);
                $table->unsignedInteger('lead_time_days')->default(7);
                $table->timestamps();
            });
        }

        // FR-C6: POS offline queue
        if (! Schema::hasTable('pos_offline_queue')) {
            Schema::create('pos_offline_queue', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('terminal_id', 50);
                $table->unsignedBigInteger('local_seq');
                $table->longText('payload_json');
                $table->string('status', 20)->default('queued'); // queued, replayed, rejected
                $table->timestamp('replayed_at')->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'terminal_id', 'local_seq']);
            });
        }
    }

    public function down(): void
    {
    }
};
