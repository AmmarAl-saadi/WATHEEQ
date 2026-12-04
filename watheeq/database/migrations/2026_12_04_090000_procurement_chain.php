<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * §06-01 — requisition → RFQ → supplier quote → purchase order.
 *
 * The tables existed as stubs (number + status only); these columns carry the
 * data the chain actually needs. Every add is guarded, so this is safe on an
 * installation that has already run an earlier copy of it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('purchase_requisitions')) {
            Schema::table('purchase_requisitions', function (Blueprint $t) {
                if (!Schema::hasColumn('purchase_requisitions', 'title')) {
                    $t->string('title', 180)->nullable();
                }
                if (!Schema::hasColumn('purchase_requisitions', 'description')) {
                    $t->text('description')->nullable();
                }
                if (!Schema::hasColumn('purchase_requisitions', 'needed_by')) {
                    $t->date('needed_by')->nullable();
                }
                if (!Schema::hasColumn('purchase_requisitions', 'estimated_total')) {
                    $t->decimal('estimated_total', 15, 3)->default(0);
                }
                if (!Schema::hasColumn('purchase_requisitions', 'approved_by')) {
                    $t->unsignedBigInteger('approved_by')->nullable();
                }
                if (!Schema::hasColumn('purchase_requisitions', 'approved_at')) {
                    $t->timestamp('approved_at')->nullable();
                }
            });
        }

        if (!Schema::hasTable('purchase_requisition_lines')) {
            Schema::create('purchase_requisition_lines', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->default(1)->index();
                $t->unsignedBigInteger('requisition_id')->index();
                $t->string('description', 255);
                $t->decimal('qty', 15, 3)->default(1);
                $t->decimal('unit_price', 15, 3)->default(0);
                $t->decimal('line_total', 15, 3)->default(0);
                $t->timestamps();
            });
        }

        if (Schema::hasTable('rfqs')) {
            Schema::table('rfqs', function (Blueprint $t) {
                if (!Schema::hasColumn('rfqs', 'due_date')) {
                    $t->date('due_date')->nullable();
                }
                if (!Schema::hasColumn('rfqs', 'invited_suppliers')) {
                    $t->json('invited_suppliers')->nullable();
                }
                if (!Schema::hasColumn('rfqs', 'awarded_quote_id')) {
                    $t->unsignedBigInteger('awarded_quote_id')->nullable();
                }
                if (!Schema::hasColumn('rfqs', 'notes')) {
                    $t->text('notes')->nullable();
                }
            });
        }

        if (Schema::hasTable('supplier_quotes')) {
            Schema::table('supplier_quotes', function (Blueprint $t) {
                if (!Schema::hasColumn('supplier_quotes', 'lead_days')) {
                    $t->unsignedInteger('lead_days')->nullable();
                }
                if (!Schema::hasColumn('supplier_quotes', 'notes')) {
                    $t->text('notes')->nullable();
                }
                if (!Schema::hasColumn('supplier_quotes', 'purchase_order_id')) {
                    $t->unsignedBigInteger('purchase_order_id')->nullable();
                }
            });
        }

        if (Schema::hasTable('purchase_orders')) {
            Schema::table('purchase_orders', function (Blueprint $t) {
                if (!Schema::hasColumn('purchase_orders', 'requisition_id')) {
                    $t->unsignedBigInteger('requisition_id')->nullable();
                }
                if (!Schema::hasColumn('purchase_orders', 'quote_id')) {
                    $t->unsignedBigInteger('quote_id')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_requisition_lines');
    }
};
