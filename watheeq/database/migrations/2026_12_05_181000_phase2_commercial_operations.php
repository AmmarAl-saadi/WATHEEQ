<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // FR-B1: CRM opportunities and pipeline
        if (! Schema::hasTable('crm_pipelines')) {
            Schema::create('crm_pipelines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('name');
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('crm_stages')) {
            Schema::create('crm_stages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('pipeline_id')->index();
                $table->string('name_ar');
                $table->string('name_en');
                $table->unsignedInteger('sort')->default(0);
                $table->unsignedInteger('probability')->default(0); // 0-100
                $table->boolean('requires_checklist')->default(false);
                $table->boolean('is_won')->default(false);
                $table->boolean('is_lost')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('crm_opportunities')) {
            Schema::create('crm_opportunities', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->unsignedBigInteger('contact_id')->nullable();
                $table->string('name');
                $table->decimal('value', 18, 3)->default(0);
                $table->string('currency', 10)->default('JOD');
                $table->unsignedBigInteger('stage_id')->index();
                $table->unsignedBigInteger('owner_id')->nullable();
                $table->date('expected_close')->nullable();
                $table->string('source')->nullable();
                $table->string('competitor')->nullable();
                $table->string('won_lost_reason')->nullable();
                $table->boolean('checklist_completed')->default(false);
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('crm_stage_history')) {
            Schema::create('crm_stage_history', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('opportunity_id')->index();
                $table->unsignedBigInteger('stage_id');
                $table->timestamp('entered_at');
                $table->timestamp('left_at')->nullable();
                $table->unsignedBigInteger('by_user_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('crm_activities')) {
            Schema::create('crm_activities', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('subject_type');
                $table->unsignedBigInteger('subject_id');
                $table->string('kind', 30); // call, meeting, email, task, site_visit
                $table->timestamp('due_at')->nullable();
                $table->unsignedBigInteger('owner_id')->nullable();
                $table->string('outcome')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        // FR-B2: Quotation versions, price lists, bundles, commissions, recurring contracts
        if (! Schema::hasTable('quotation_versions')) {
            Schema::create('quotation_versions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('quotation_id')->index();
                $table->unsignedInteger('version');
                $table->longText('snapshot_json');
                $table->string('change_reason')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('frozen_at')->nullable();
                $table->timestamps();
                $table->unique(['quotation_id', 'version']);
            });
        }

        if (! Schema::hasTable('price_lists')) {
            Schema::create('price_lists', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('name');
                $table->string('currency', 10)->default('JOD');
                $table->date('valid_from')->nullable();
                $table->date('valid_to')->nullable();
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('price_list_items')) {
            Schema::create('price_list_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('price_list_id')->index();
                $table->unsignedBigInteger('product_id')->index();
                $table->decimal('min_qty', 18, 3)->default(1);
                $table->decimal('price', 18, 3);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('sales_contracts')) {
            Schema::create('sales_contracts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('customer_id')->index();
                $table->string('name');
                $table->string('frequency', 20)->default('monthly');
                $table->date('start_date');
                $table->date('end_date')->nullable();
                $table->decimal('amount', 18, 3);
                $table->string('status', 20)->default('active');
                $table->timestamps();
            });
        }

        // FR-B3: Debit notes and settlement reconciliation
        if (! Schema::hasTable('debit_notes')) {
            Schema::create('debit_notes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('supplier_id')->index();
                $table->unsignedBigInteger('purchase_invoice_id')->nullable();
                $table->string('reason')->nullable();
                $table->decimal('subtotal', 18, 3)->default(0);
                $table->decimal('tax_amount', 18, 3)->default(0);
                $table->decimal('total', 18, 3)->default(0);
                $table->string('status', 20)->default('draft');
                $table->unsignedBigInteger('journal_entry_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('payment_allocations')) {
            Schema::create('payment_allocations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('voucher_id')->index();
                $table->string('document_type');
                $table->unsignedBigInteger('document_id');
                $table->decimal('amount', 18, 3);
                $table->timestamps();
            });
        }

        // FR-B4: Stock reservations & partial delivery notes
        if (! Schema::hasTable('stock_reservations')) {
            Schema::create('stock_reservations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('warehouse_id')->index();
                $table->unsignedBigInteger('product_id')->index();
                $table->string('document_type');
                $table->unsignedBigInteger('document_id');
                $table->decimal('qty', 18, 3);
                $table->timestamp('expires_at')->nullable();
                $table->string('status', 20)->default('active'); // active, released, fulfilled
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('delivery_notes')) {
            Schema::create('delivery_notes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('sales_order_id')->index();
                $table->date('delivery_date');
                $table->string('status', 20)->default('posted');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('delivery_note_lines')) {
            Schema::create('delivery_note_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('delivery_note_id')->index();
                $table->unsignedBigInteger('product_id');
                $table->decimal('qty', 18, 3);
                $table->timestamps();
            });
        }

        // FR-B5: Customer communication & portal
        if (! Schema::hasTable('message_deliveries')) {
            Schema::create('message_deliveries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('channel', 20); // email, whatsapp
                $table->string('to_address');
                $table->string('document_type');
                $table->unsignedBigInteger('document_id');
                $table->string('status', 20)->default('pending'); // pending, sent, failed
                $table->string('provider_id')->nullable();
                $table->text('error')->nullable();
                $table->unsignedInteger('attempts')->default(0);
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('portal_tokens')) {
            Schema::create('portal_tokens', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('customer_id')->index();
                $table->string('token_hash', 64)->unique();
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
    }
};
